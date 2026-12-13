<?php

use App\Models\User;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Events\ApprovalCompleted;
use App\Modules\Core\Events\ApprovalRequested;
use App\Modules\Core\Exceptions\ApprovalRequiredException;
use App\Modules\Core\Filament\Resources\ApprovalRuleResource;
use App\Modules\Core\Models\ApprovalRule;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Notifications\ApprovalStepAssignedNotification;
use App\Modules\Core\Services\AccessService;
use App\Modules\Core\Services\Approvals;
use App\Modules\Core\Services\BranchContext;
use App\Support\BaseDocument;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;

final class SampleApprovableOrder extends BaseDocument
{
    protected $table = 'sample_approvable_orders';

    protected $guarded = [];

    public function approvalDocumentType(): string
    {
        return 'sales_order';
    }
}

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        RolesAndPermissionsSeeder::class,
    ]);

    Schema::create('sample_approvable_orders', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('branch_id');
        $table->string('document_no');
        $table->string('status')->default('draft');
        $table->timestamp('posted_at')->nullable();
        $table->unsignedBigInteger('posted_by')->nullable();
        $table->timestamps();
    });
});

afterEach(function (): void {
    app(BranchContext::class)->clear();
    Schema::dropIfExists('sample_approvable_orders');
});

it('runs multi-step sequential approvals, notifies each next approver, and gates posting until approved', function (): void {
    Notification::fake();
    Event::fake([ApprovalRequested::class, ApprovalCompleted::class]);

    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    $access = app(AccessService::class);
    app(BranchContext::class)->setBranch($sha->id);

    $requester = User::factory()->create();
    $salesManager = User::factory()->create();
    $owner = User::factory()->create();

    $access->assignRole($requester, 'Order Desk', $sha->id);
    $access->assignRole($salesManager, 'Sales Manager', $sha->id);
    $access->assignRole($owner, 'Owner/General Manager', null);

    ApprovalRule::query()->create([
        'document_type' => 'sales_order',
        'branch_id' => null,
        'min_value' => '100000.00',
        'max_value' => null,
        'steps' => ['Sales Manager', 'Owner/General Manager'],
        'is_active' => true,
    ]);

    $order = SampleApprovableOrder::query()->create([
        'document_no' => 'SHA-SO-000001',
        'status' => 'draft',
    ]);

    $request = Approvals::request($order, '150000.00', $requester);

    expect($request)->not->toBeNull()
        ->and($request->status)->toBe('pending')
        ->and($request->steps)->toHaveCount(2);

    Event::assertDispatched(ApprovalRequested::class);
    Notification::assertSentTo($salesManager, ApprovalStepAssignedNotification::class);
    Notification::assertNotSentTo($owner, ApprovalStepAssignedNotification::class);

    // Cannot post while pending
    expect(fn () => $order->post($requester))->toThrow(ApprovalRequiredException::class);

    $step1 = $request->steps[0];
    $step2 = $request->steps[1];

    // Cannot skip step 1
    expect(fn () => Approvals::approve($step2, $owner))->toThrow(DomainException::class);

    // Wrong role cannot approve step 1
    expect(fn () => Approvals::approve($step1, $owner))->toThrow(AuthorizationException::class);

    // Approve step 1 -> notifies step 2 (Owner)
    $afterStep1 = Approvals::approve($step1, $salesManager, 'Verified customer balance');
    expect($afterStep1->status)->toBe('pending');
    Notification::assertSentTo($owner, ApprovalStepAssignedNotification::class);

    // Still cannot post until step 2 is approved
    expect(fn () => $order->post($requester))->toThrow(ApprovalRequiredException::class);

    // Approve step 2 -> request approved -> posting succeeds
    $afterStep2 = Approvals::approve($step2, $owner, 'Approved for release');
    expect($afterStep2->status)->toBe('approved')
        ->and($afterStep2->completed_at)->not->toBeNull();

    Event::assertDispatched(ApprovalCompleted::class);

    $order->post($requester);
    expect($order->fresh()->isPosted())->toBeTrue();
});

it('rejects requests, skips remaining steps, enforces SoD, and blocks posting on rejected documents', function (): void {
    Notification::fake();

    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    $access = app(AccessService::class);
    app(BranchContext::class)->setBranch($sha->id);

    $salesManager = User::factory()->create();
    $otherSalesManager = User::factory()->create();

    $access->assignRole($salesManager, 'Sales Manager', $sha->id);
    $access->assignRole($otherSalesManager, 'Sales Manager', $sha->id);

    ApprovalRule::query()->create([
        'document_type' => 'sales_order',
        'branch_id' => $sha->id,
        'min_value' => '50000.00',
        'max_value' => '200000.00',
        'steps' => ['Sales Manager', 'Owner/General Manager'],
        'is_active' => true,
    ]);

    $order = SampleApprovableOrder::query()->create([
        'document_no' => 'SHA-SO-000002',
        'status' => 'draft',
    ]);

    // Below threshold returns null (no approval required)
    expect(Approvals::request($order, '10000.00', $salesManager))->toBeNull();

    $request = Approvals::request($order, '75000.00', $salesManager);
    expect($request)->not->toBeNull();

    $step1 = $request->steps[0];

    // Requester cannot self-approve
    expect(fn () => Approvals::approve($step1, $salesManager))
        ->toThrow(AuthorizationException::class, 'Separation of duties');

    // Distinct Sales Manager rejects
    $rejected = Approvals::reject($step1, $otherSalesManager, 'Price tier mismatch');

    expect($rejected->status)->toBe('rejected')
        ->and($rejected->steps[0]->status)->toBe('rejected')
        ->and($rejected->steps[1]->status)->toBe('skipped');

    expect(fn () => $order->post($salesManager))->toThrow(ApprovalRequiredException::class);
});

it('discovers ApprovalRuleResource in Filament under Administration', function (): void {
    $panel = Filament::getPanel('admin');
    expect($panel->getResources())->toContain(ApprovalRuleResource::class);

    $owner = User::factory()->create();
    app(AccessService::class)->assignRole($owner, 'Owner/General Manager', null);

    $this->actingAs($owner)
        ->get('/admin/approval-rules')
        ->assertOk()
        ->assertSee('Approval Rules');
});
