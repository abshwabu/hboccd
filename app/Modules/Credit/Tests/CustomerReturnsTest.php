<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Credit\Contracts\CustomerReturnServiceContract;
use App\Modules\Credit\Contracts\PrepaidLedgerServiceContract;
use App\Modules\Credit\Models\CustomerReturn;
use App\Modules\Parties\Models\Customer;
use App\Modules\Warehouse\Database\Seeders\WarehouseLayoutSeeder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        RolesAndPermissionsSeeder::class,
        SettingsSeeder::class,
        DocumentSequenceSeeder::class,
        CatalogDemoSeeder::class,
        WarehouseLayoutSeeder::class,
    ]);

    $this->sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($this->sha->id);

    $orderDeskRoleId = (int) DB::table('roles')->where('name', 'Order Desk')->value('id');
    $storeRoleId = (int) DB::table('roles')->where('name', 'Storekeeper')->value('id');
    $qaRoleId = (int) DB::table('roles')->where('name', 'Quality and Safety Officer')->value('id');
    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');

    $this->creator = User::factory()->create();
    $this->supervisor = User::factory()->create();
    $this->storekeeper = User::factory()->create();
    $this->qa = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $this->creator->id, 'role_id' => $orderDeskRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->supervisor->id, 'role_id' => $gmRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->storekeeper->id, 'role_id' => $storeRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->qa->id, 'role_id' => $qaRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $this->cokeRgbId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $this->batchId = (int) DB::table('batches')->insertGetId([
        'product_id' => $this->cokeRgbId,
        'batch_code' => 'B-RET-001',
        'production_date' => '2026-10-01',
        'expiry_date' => '2027-06-01',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $returnsZoneId = (int) DB::table('zones')->where('branch_id', $this->sha->id)->where('type', 'returns')->value('id');
    $this->returnsLocId = (int) DB::table('locations')->where('branch_id', $this->sha->id)->where('zone_id', $returnsZoneId)->value('id');

    $this->customer = Customer::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'code' => 'CUS-RET-01',
        'name' => 'Tadesse Market',
        'type' => 'account',
        'status' => 'active',
        'credit_limit' => '100000.00',
        'terms_days' => 14,
        'created_by' => $this->supervisor->id,
    ]);
});

test('customer return enforces 48h window, evidence, supervisor SoD, quarantine intake, quality decision, and credit note to prepaid or invoice', function (): void {
    /** @var CustomerReturnServiceContract $returns */
    $returns = app(CustomerReturnServiceContract::class);
    $now = CarbonImmutable::now('Africa/Addis_Ababa');

    $invoiceId = (int) DB::table('sales_invoices')->insertGetId([
        'invoice_no' => 'INV-RET-1',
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
        'posted_at' => $now->subHours(12),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // 1. Missing evidence rejected
    expect(fn () => $returns->requestReturn(
        $this->sha->id,
        $this->customer->id,
        $invoiceId,
        CustomerReturn::REASON_TRANSIT_DAMAGE,
        [],
        [['product_id' => $this->cokeRgbId, 'batch_id' => $this->batchId, 'qty_units' => 24, 'line_credit_etb' => '705.00']],
        $this->creator,
        $now,
    ))->toThrow(DomainException::class, 'evidence');

    // 2. Outside 48h window rejected
    expect(fn () => $returns->requestReturn(
        $this->sha->id,
        $this->customer->id,
        $invoiceId,
        CustomerReturn::REASON_TRANSIT_DAMAGE,
        ['evidence/photo1.jpg'],
        [['product_id' => $this->cokeRgbId, 'batch_id' => $this->batchId, 'qty_units' => 24, 'line_credit_etb' => '705.00']],
        $this->creator,
        $now->addHours(60),
    ))->toThrow(DomainException::class, 'window expired');

    // 3. Valid request within 48h
    $ret = $returns->requestReturn(
        $this->sha->id,
        $this->customer->id,
        $invoiceId,
        CustomerReturn::REASON_QUALITY_DEFECT,
        ['evidence/defect.jpg'],
        [['product_id' => $this->cokeRgbId, 'batch_id' => $this->batchId, 'qty_units' => 24, 'line_credit_etb' => '705.00']],
        $this->creator,
        $now,
    );
    expect($ret->status)->toBe(CustomerReturn::STATUS_REQUESTED);
    expect($ret->credit_amount)->toBe('705.00');

    // 4. Creator cannot approve (permission / SoD)
    expect(fn () => $returns->approveReturn($ret, $this->creator))
        ->toThrow(Exception::class);

    // 5. Supervisor approves -> storekeeper receives into Module 07 quarantine_case
    $ret = $returns->approveReturn($ret, $this->supervisor);
    expect($ret->status)->toBe(CustomerReturn::STATUS_APPROVED);

    $ret = $returns->receiveIntoQuarantine($ret, $this->returnsLocId, $this->storekeeper);
    expect($ret->status)->toBe(CustomerReturn::STATUS_RECEIVED);
    expect($ret->quarantine_case_ids)->toHaveCount(1);
    expect(DB::table('quarantine_cases')->where('id', $ret->quarantine_case_ids[0])->exists())->toBeTrue();

    // 6. Credit note blocked before QA decision
    expect(fn () => $returns->issueCreditNote($ret, $this->supervisor, 'prepaid'))
        ->toThrow(DomainException::class, 'Quality');

    // 7. QA decides -> credit note issued to prepaid ledger
    $ret = $returns->recordQualityDecision($ret, 'claim', $this->qa, 'Bottler flat seal defect');
    expect($ret->status)->toBe(CustomerReturn::STATUS_DECIDED);

    $ret = $returns->issueCreditNote($ret, $this->supervisor, 'prepaid');
    expect($ret->status)->toBe(CustomerReturn::STATUS_CREDITED);
    expect($ret->credit_note_no)->not->toBeNull();
    expect(app(PrepaidLedgerServiceContract::class)->balance($this->sha->id, $this->customer->id))->toBe('705.00');
});
