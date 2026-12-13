<?php

use App\Models\User;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Exceptions\DeviationRequiredException;
use App\Modules\Core\Filament\Components\AttachmentUpload;
use App\Modules\Core\Filament\Pages\DowntimeAuditReport;
use App\Modules\Core\Filament\Resources\AuditLogResource;
use App\Modules\Core\Filament\Resources\AuditLogResource\Pages\ListAuditLogs;
use App\Modules\Core\Filament\Resources\DeviationLogResource;
use App\Modules\Core\Models\Attachment;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Services\AccessService;
use App\Modules\Core\Services\BranchContext;
use App\Modules\Core\Services\Deviations;
use App\Modules\Core\Services\NotificationService;
use App\Support\BaseDocument;
use App\Support\Concerns\Archivable;
use App\Support\Concerns\SupportsDowntimeEntry;
use App\Support\Exceptions\ImmutableDocumentException;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

final class SampleControlledDoc extends BaseDocument
{
    use Archivable;
    use SupportsDowntimeEntry;

    protected $table = 'sample_controlled_docs';

    protected $guarded = [];
}

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        RolesAndPermissionsSeeder::class,
    ]);

    Schema::create('sample_controlled_docs', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('branch_id');
        $table->string('document_no');
        $table->string('status')->default('draft');
        $table->timestamp('occurred_at')->nullable();
        $table->text('late_entry_reason')->nullable();
        $table->string('manual_document_no')->nullable();
        $table->timestamp('archived_at')->nullable();
        $table->timestamps();
    });
});

afterEach(function (): void {
    app(BranchContext::class)->clear();
    Schema::dropIfExists('sample_controlled_docs');
});

it('records automatic Auditable entries, enforces DB-level append-only triggers, and exports CSV in Filament', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    $owner = User::factory()->create();
    app(AccessService::class)->assignRole($owner, 'Owner/General Manager', null);
    app(BranchContext::class)->setBranch($sha->id);

    $this->actingAs($owner);

    $doc = SampleControlledDoc::query()->create([
        'document_no' => 'SHA-DOC-001',
        'status' => 'draft',
    ]);

    $doc->update(['document_no' => 'SHA-DOC-002']);

    $logs = AuditLog::query()
        ->where('auditable_type', SampleControlledDoc::class)
        ->where('auditable_id', $doc->id)
        ->orderBy('id')
        ->get();

    expect($logs)->toHaveCount(2)
        ->and($logs[0]->action)->toBe('created')
        ->and($logs[1]->action)->toBe('updated')
        ->and($logs[1]->old_values)->toBe(['document_no' => 'SHA-DOC-001'])
        ->and($logs[1]->new_values)->toBe(['document_no' => 'SHA-DOC-002']);

    // Raw DB UPDATE and DELETE blocked by database trigger
    expect(fn () => DB::table('audit_logs')->where('id', $logs[0]->id)->update(['action' => 'tampered']))
        ->toThrow(QueryException::class);

    expect(fn () => DB::table('audit_logs')->where('id', $logs[0]->id)->delete())
        ->toThrow(QueryException::class);

    // Filament read-only AuditLog viewer & CSV export
    expect(Filament::getPanel('admin')->getResources())->toContain(AuditLogResource::class)
        ->and(AuditLogResource::canCreate())->toBeFalse();

    $this->get('/admin/audit-logs')->assertOk()->assertSee('Audit Logs');

    $csvResponse = (new ListAuditLogs)->exportCsv();
    expect($csvResponse->headers->get('Content-Type'))->toContain('text/csv');
});

it('blocks actions with Deviations::require until approved by a distinct authorized user', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    $access = app(AccessService::class);
    app(BranchContext::class)->setBranch($sha->id);

    $requester = User::factory()->create();
    $owner = User::factory()->create();
    $access->assignRole($requester, 'Storekeeper', $sha->id);
    $access->assignRole($owner, 'Owner/General Manager', null);

    $doc = SampleControlledDoc::query()->create([
        'document_no' => 'SHA-DEV-001',
        'status' => 'draft',
    ]);

    expect(fn () => Deviations::require('fefo_override', $doc))
        ->toThrow(DeviationRequiredException::class);

    $deviation = Deviations::request('fefo_override', 'Customer requested newer batch for export', $doc, $requester);

    // Still blocked while pending
    expect(fn () => Deviations::require('fefo_override', $doc))
        ->toThrow(DeviationRequiredException::class);

    // Self-approval blocked
    expect(fn () => Deviations::approve($deviation, $requester))
        ->toThrow(AuthorizationException::class);

    Deviations::approve($deviation, $owner);

    $approved = Deviations::require('fefo_override', $doc);
    expect($approved->id)->toBe($deviation->id)
        ->and($approved->status)->toBe('approved');

    expect(Filament::getPanel('admin')->getResources())->toContain(DeviationLogResource::class);
});

it('stores private attachments with thumbnails via field API, enforces Archivable retention, and delivers notifications', function (): void {
    Storage::fake('local');

    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    $user = User::factory()->create();
    app(BranchContext::class)->setBranch($sha->id);

    expect(AttachmentUpload::make())->toBeInstanceOf(FileUpload::class);

    $photo = UploadedFile::fake()->image('delivery-proof.jpg', 800, 600);

    $upload = $this->actingAs($user, 'sanctum')
        ->postJson('/api/field/v1/attachments', [
            'file' => $photo,
            'attachable_type' => SampleControlledDoc::class,
            'attachable_id' => 1,
            'branch_id' => $sha->id,
        ])
        ->assertCreated();

    $attachmentId = $upload->json('attachment.id');
    $path = $upload->json('attachment.path');
    $thumbPath = $upload->json('attachment.thumbnail_path');

    expect($path)->toBeString()->not->toBeEmpty()
        ->and($thumbPath)->toBeString()->not->toBeEmpty();

    Storage::disk('local')->assertExists($path);
    Storage::disk('local')->assertExists($thumbPath);

    // Retention flag: archive instead of hard delete
    /** @var Attachment $attachment */
    $attachment = Attachment::query()->findOrFail($attachmentId);
    expect(fn () => $attachment->delete())->toThrow(ImmutableDocumentException::class);

    $attachment->archive();
    expect($attachment->fresh()->isArchived())->toBeTrue();

    // Notifications: database + mail + Field API feed & read
    app(NotificationService::class)->notify($user, 'Dispatch Alert', 'Van load #12 ready for release.');

    $feed = $this->actingAs($user, 'sanctum')
        ->getJson('/api/field/v1/notifications')
        ->assertOk();

    expect($feed->json('unread_count'))->toBe(1)
        ->and($feed->json('notifications.0.data.title'))->toBe('Dispatch Alert');

    $notifId = $feed->json('notifications.0.id');

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/field/v1/notifications/{$notifId}/read")
        ->assertOk();

    expect($user->fresh()->unreadNotifications()->count())->toBe(0);
});

it('supports permission-gated downtime backdating and lists late entries in DowntimeAuditReport', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    $access = app(AccessService::class);
    app(BranchContext::class)->setBranch($sha->id);

    $cashier = User::factory()->create();
    $owner = User::factory()->create();
    $access->assignRole($cashier, 'Cashier', $sha->id);
    $access->assignRole($owner, 'Owner/General Manager', null);

    $doc = SampleControlledDoc::query()->create([
        'document_no' => 'SHA-DT-001',
        'status' => 'draft',
    ]);

    expect(fn () => $doc->applyDowntimeEntry('2026-12-10 09:30:00', 'Power outage', 'MAN-2026-088', $cashier))
        ->toThrow(AuthorizationException::class);

    $doc->applyDowntimeEntry('2026-12-10 09:30:00', 'Power outage', 'MAN-2026-088', $owner);
    $doc->refresh();

    expect($doc->manual_document_no)->toBe('MAN-2026-088')
        ->and($doc->late_entry_reason)->toBe('Power outage');

    expect(Filament::getPanel('admin')->getPages())->toContain(DowntimeAuditReport::class);

    $this->actingAs($owner)
        ->get('/admin/downtime-audit-report')
        ->assertOk()
        ->assertSee('MAN-2026-088')
        ->assertSee('Power outage');
});
