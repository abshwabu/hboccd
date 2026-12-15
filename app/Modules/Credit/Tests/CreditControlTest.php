<?php

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Credit\Contracts\CreditControlServiceContract;
use App\Modules\Credit\Models\CreditException;
use App\Modules\Parties\Models\Customer;
use App\Modules\Sales\Contracts\CreditPolicyContract;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        RolesAndPermissionsSeeder::class,
        SettingsSeeder::class,
        DocumentSequenceSeeder::class,
    ]);

    $this->sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($this->sha->id);

    $orderDeskRoleId = (int) DB::table('roles')->where('name', 'Order Desk')->value('id');
    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');

    $this->requester = User::factory()->create();
    $this->manager = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $this->requester->id, 'role_id' => $orderDeskRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->manager->id, 'role_id' => $gmRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $this->customer = Customer::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'code' => 'CUS-CR-01',
        'name' => 'Girma Traders',
        'type' => 'account',
        'status' => 'active',
        'credit_limit' => '50000.00',
        'terms_days' => 14,
        'created_by' => $this->manager->id,
    ]);
});

test('EnrichedCreditPolicy blocks walk-ins, checks open exposure + new invoice against limit, and auto-blocks overdue accounts immediately', function (): void {
    /** @var CreditPolicyContract $policy */
    $policy = app(CreditPolicyContract::class);

    // 1. Walk-ins never get credit
    $walkin = $policy->check($this->sha->id, null, '1000.00');
    expect($walkin->allowed)->toBeFalse();
    expect($walkin->reason)->toContain('Walk-in');

    // 2. Within limit & no overdue -> allowed
    $ok = $policy->check($this->sha->id, $this->customer->id, '20000.00');
    expect($ok->allowed)->toBeTrue();

    // 3. Seed an unpaid posted invoice 20 days ago (past 14-day terms)
    DB::table('sales_invoices')->insert([
        'invoice_no' => 'INV-SHA-2026-000001',
        'branch_id' => $this->sha->id,
        'customer_id' => $this->customer->id,
        'channel' => 'depot',
        'goods_pre_vat' => '10000.00',
        'vat_total' => '1500.00',
        'goods_incl_vat' => '11500.00',
        'deposit_total' => '0.00',
        'empties_credit_total' => '0.00',
        'net_due' => '11500.00',
        'status' => 'posted',
        'posted_at' => CarbonImmutable::now('Africa/Addis_Ababa')->subDays(20),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // Instant blocking at invoice time
    $blocked = $policy->check($this->sha->id, $this->customer->id, '5000.00');
    expect($blocked->allowed)->toBeFalse();
    expect($blocked->overdueCount)->toBe(1);
    expect($blocked->reason)->toContain('overdue');
    expect(DB::table('customers')->where('id', $this->customer->id)->value('credit_blocked_at'))->not->toBeNull();
});

test('credit_exceptions enforce SoD (requester cannot approve), unblock customer, and are single-use by default', function (): void {
    /** @var CreditControlServiceContract $control */
    $control = app(CreditControlServiceContract::class);
    /** @var CreditPolicyContract $policy */
    $policy = app(CreditPolicyContract::class);

    // Block customer due to credit limit
    $ex = $control->requestException(
        branchId: $this->sha->id,
        customerId: $this->customer->id,
        invoiceId: null,
        reason: 'Holiday stock-up approved by owner',
        expiresAt: CarbonImmutable::now('Africa/Addis_Ababa')->addHours(12),
        requester: $this->manager,
        singleUse: true,
    );

    // SoD: manager who requested cannot approve
    expect(fn () => $control->approveException($ex, $this->manager))
        ->toThrow(DomainException::class, 'Separation of duties');

    // Request by Order Desk, approve by Manager -> succeeds
    $ex2 = $control->requestException(
        branchId: $this->sha->id,
        customerId: $this->customer->id,
        invoiceId: null,
        reason: 'One-time limit override',
        expiresAt: CarbonImmutable::now('Africa/Addis_Ababa')->addHours(12),
        requester: $this->requester,
        singleUse: true,
    );
    $approved = $control->approveException($ex2, $this->manager);
    expect($approved->status)->toBe(CreditException::STATUS_APPROVED);

    // First over-limit check succeeds and consumes single-use exception
    $first = $policy->check($this->sha->id, $this->customer->id, '75000.00');
    expect($first->allowed)->toBeTrue();
    expect($approved->refresh()->status)->toBe(CreditException::STATUS_CONSUMED);

    // Second over-limit check is blocked again because exception was single-use
    $second = $policy->check($this->sha->id, $this->customer->id, '75000.00');
    expect($second->allowed)->toBeFalse();
    expect($second->reason)->toContain('Credit limit exceeded');
});

test('credit:evaluate nightly command sets and clears credit_blocked_at, and account review workflow tracks due accounts', function (): void {
    /** @var CreditControlServiceContract $control */
    $control = app(CreditControlServiceContract::class);

    $invId = (int) DB::table('sales_invoices')->insertGetId([
        'invoice_no' => 'INV-SHA-2026-000002',
        'branch_id' => $this->sha->id,
        'customer_id' => $this->customer->id,
        'channel' => 'depot',
        'goods_pre_vat' => '5000.00',
        'vat_total' => '750.00',
        'goods_incl_vat' => '5750.00',
        'deposit_total' => '0.00',
        'empties_credit_total' => '0.00',
        'net_due' => '5750.00',
        'status' => 'posted',
        'posted_at' => CarbonImmutable::now('Africa/Addis_Ababa')->subDays(25),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // Nightly command blocks customer
    Artisan::call('credit:evaluate', ['--branch' => $this->sha->id]);
    expect(DB::table('customers')->where('id', $this->customer->id)->value('credit_blocked_at'))->not->toBeNull();

    // Pay the overdue invoice -> unblockOnPayment clears credit_blocked_at
    DB::table('payments')->insert([
        'payment_no' => 'PAY-SHA-2026-000001',
        'branch_id' => $this->sha->id,
        'customer_id' => $this->customer->id,
        'invoice_id' => $invId,
        'method' => 'cash',
        'amount' => '5750.00',
        'status' => 'confirmed',
        'received_by' => $this->manager->id,
        'confirmed_by' => $this->manager->id,
        'confirmed_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect($control->unblockOnPayment($this->sha->id, $this->customer->id))->toBeTrue();
    expect(DB::table('customers')->where('id', $this->customer->id)->value('credit_blocked_at'))->toBeNull();

    // Account review workflow: unset next_review_date appears in due list; completing review removes it
    $due = $control->accountsDueForReview($this->sha->id);
    expect(collect($due)->pluck('customer_id')->all())->toContain($this->customer->id);

    $control->completeAccountReview(
        $this->sha->id,
        $this->customer->id,
        CarbonImmutable::now('Africa/Addis_Ababa')->addMonths(3),
        $this->manager,
        'Quarterly review passed',
    );

    $dueAfter = $control->accountsDueForReview($this->sha->id);
    expect(collect($dueAfter)->pluck('customer_id')->all())->not->toContain($this->customer->id);
});
