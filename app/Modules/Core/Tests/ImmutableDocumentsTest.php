<?php

use App\Models\User;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Core\Events\DocumentPosted;
use App\Modules\Core\Events\DocumentReversed;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\DocumentReversal;
use App\Modules\Core\Services\AccessService;
use App\Modules\Core\Services\BranchContext;
use App\Modules\Core\Services\Settings;
use App\Support\BaseDocument;
use App\Support\Exceptions\ImmutableDocumentException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;

final class SamplePostableInvoice extends BaseDocument
{
    protected $table = 'sample_postable_invoices';

    protected $guarded = [];

    public function documentPermissionPrefix(): string
    {
        return 'sales.invoices';
    }
}

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        RolesAndPermissionsSeeder::class,
        SettingsSeeder::class,
    ]);

    Schema::create('sample_postable_invoices', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('branch_id');
        $table->string('document_no');
        $table->string('status')->default('draft');
        $table->timestamp('posted_at')->nullable();
        $table->unsignedBigInteger('posted_by')->nullable();
        $table->timestamp('reversed_at')->nullable();
        $table->unsignedBigInteger('reversed_by')->nullable();
        $table->timestamps();
    });
});

afterEach(function (): void {
    app(BranchContext::class)->clear();
    Schema::dropIfExists('sample_postable_invoices');
});

it('allows draft edits and deletes, posts immutably, and blocks updates or deletes after posting', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    $user = User::factory()->create();
    app(BranchContext::class)->setBranch($sha->id);

    Event::fake([DocumentPosted::class]);

    $draft = SamplePostableInvoice::query()->create([
        'document_no' => 'SHA-INV-000001',
        'status' => 'draft',
    ]);

    $draft->update(['document_no' => 'SHA-INV-000002']);
    expect($draft->fresh()->document_no)->toBe('SHA-INV-000002')
        ->and($draft->isDraft())->toBeTrue();

    $draft->post($user);
    $draft->refresh();

    expect($draft->status)->toBe('posted')
        ->and($draft->isPosted())->toBeTrue()
        ->and($draft->isImmutable())->toBeTrue()
        ->and($draft->posted_by)->toBe($user->id);

    Event::assertDispatched(DocumentPosted::class);

    expect(fn () => $draft->update(['document_no' => 'TAMPERED']))
        ->toThrow(ImmutableDocumentException::class);

    expect(fn () => $draft->delete())
        ->toThrow(ImmutableDocumentException::class);

    expect(fn () => $draft->post($user))
        ->toThrow(ImmutableDocumentException::class);
});

it('reverses posted documents with permission, creates an append-only reversal record, and enforces supervisor approval when configured', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    $access = app(AccessService::class);
    app(BranchContext::class)->setBranch($sha->id);

    $cashier = User::factory()->create();
    $accountant = User::factory()->create();
    $salesManager = User::factory()->create();

    $access->assignRole($cashier, 'Cashier', $sha->id);
    $access->assignRole($accountant, 'Finance/Accountant', $sha->id);
    $access->assignRole($salesManager, 'Sales Manager', $sha->id);

    $invoice = SamplePostableInvoice::query()->create([
        'document_no' => 'SHA-INV-000010',
        'status' => 'draft',
    ])->post($accountant);

    // Cashier lacks sales.invoices.reverse permission
    expect(fn (): DocumentReversal => $invoice->reverse('Wrong price', $cashier))
        ->toThrow(AuthorizationException::class);

    // Enable supervisor approval requirement for SHA branch
    Settings::set('reversal_requires_supervisor_approval', true, $sha->id);

    // Missing supervisor approver is blocked
    expect(fn (): DocumentReversal => $invoice->reverse('Wrong price', $accountant))
        ->toThrow(AuthorizationException::class, 'Supervisor approval');

    // Self-approval is blocked (SoD)
    expect(fn (): DocumentReversal => $invoice->reverse('Wrong price', $salesManager, $salesManager))
        ->toThrow(AuthorizationException::class, 'Separation of duties');

    // Approver without sales.invoices.approve is blocked
    expect(fn (): DocumentReversal => $invoice->reverse('Wrong price', $accountant, $cashier))
        ->toThrow(AuthorizationException::class, 'sales.invoices.approve');

    Event::fake([DocumentReversed::class]);

    // Authorized distinct supervisor succeeds
    $reversal = $invoice->reverse('Duplicate invoice entry', $accountant, $salesManager);
    $invoice->refresh();

    expect($reversal)->toBeInstanceOf(DocumentReversal::class)
        ->and($reversal->reason)->toBe('Duplicate invoice entry')
        ->and($reversal->reversed_by)->toBe($accountant->id)
        ->and($reversal->approved_by)->toBe($salesManager->id)
        ->and($invoice->status)->toBe('reversed')
        ->and($invoice->isReversed())->toBeTrue()
        ->and($invoice->reversal?->id)->toBe($reversal->id);

    Event::assertDispatched(DocumentReversed::class);

    // Reversing again is forbidden, and the reversal record itself is append-only
    expect(fn (): DocumentReversal => $invoice->reverse('Again', $accountant, $salesManager))
        ->toThrow(ImmutableDocumentException::class);

    expect(fn () => $reversal->update(['reason' => 'Tampered']))
        ->toThrow(ImmutableDocumentException::class);

    expect(fn () => $reversal->delete())
        ->toThrow(ImmutableDocumentException::class);
});
