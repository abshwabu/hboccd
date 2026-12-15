<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Parties\Database\Seeders\PartiesReferenceSeeder;
use App\Modules\Parties\Models\Customer;
use App\Modules\Van\Models\CreditSaleDeclaration;
use App\Modules\Van\Models\DeliveryOrder;
use App\Modules\Van\Models\Trip;
use App\Modules\Van\Models\TripBreakage;
use App\Modules\Van\Models\TripEmptiesLine;
use App\Modules\Van\Models\TripExpense;
use App\Modules\Van\Models\TripIncident;
use App\Modules\Van\Models\TripLoadLine;
use App\Modules\Van\Models\TripSettlement;
use App\Support\Exceptions\ImmutableDocumentException;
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
        PartiesReferenceSeeder::class,
    ]);

    $this->sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    $this->kof = Branch::query()->where('code', 'KOF')->firstOrFail();
    app(BranchContextContract::class)->setBranch($this->sha->id);

    $this->salesman = User::factory()->create();
    $this->cokeRgbId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $this->crateItemId = (int) DB::table('returnable_items')->where('type', 'crate')->value('id');

    $this->customer = Customer::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'code' => 'CUST-VAN-01',
        'name' => 'Shashemene Van Credit Customer',
        'type' => Customer::TYPE_ACCOUNT,
        'status' => Customer::STATUS_ACTIVE,
        'credit_limit' => '100000.00',
    ]);
});

test('all van and delivery sales tables persist cleanly, derive sold quantity, enforce immutability and branch scoping', function (): void {
    $trip = Trip::query()->create([
        'trip_no' => 'VL-SHA-2026-000001',
        'branch_id' => $this->sha->id,
        'trip_type' => Trip::TYPE_VAN,
        'vehicle' => 'OR-3-VAN-01',
        'salesman_id' => $this->salesman->id,
        'trip_date' => '2026-12-15',
        'status' => Trip::STATUS_REQUESTED,
        'created_by' => $this->salesman->id,
    ]);

    // Decision D13: 2400 opening + 240 topup - 48 midday return - 24 breakage - 480 counted return = 2088 sold units (87 cases)
    $loadLine = TripLoadLine::query()->create([
        'trip_id' => $trip->id,
        'product_id' => $this->cokeRgbId,
        'opening_units' => 2400,
        'topup_units' => 240,
        'midday_return_units' => 48,
        'breakage_units' => 24,
        'counted_on_return_units' => 480,
    ]);
    expect($loadLine->derivedSoldUnits())->toBe(2088);

    TripEmptiesLine::query()->create([
        'trip_id' => $trip->id,
        'returnable_item_id' => $this->crateItemId,
        'opening_qty' => 10,
        'counted_qty' => 97,
        'condition' => TripEmptiesLine::CONDITION_GOOD,
    ]);

    TripBreakage::query()->create([
        'branch_id' => $this->sha->id,
        'trip_id' => $trip->id,
        'product_id' => $this->cokeRgbId,
        'qty' => 24,
        'reason' => 'Road bump dropped 1 crate',
        'photo' => 'breakages/trip1.jpg',
        'recorded_by' => $this->salesman->id,
    ]);

    $expense = TripExpense::query()->create([
        'branch_id' => $this->sha->id,
        'trip_id' => $trip->id,
        'category' => 'fuel',
        'amount' => '1250.50',
        'receipt_photo' => 'receipts/fuel1.jpg',
        'within_cap' => true,
    ]);
    expect($expense->amount)->toBe('1250.50');

    $incident = TripIncident::query()->create([
        'branch_id' => $this->sha->id,
        'trip_id' => $trip->id,
        'type' => TripIncident::TYPE_BREAKDOWN,
        'police_report_ref' => null,
        'supervisor_count' => ['cases_intact' => 80],
        'insurance_claim_status' => TripIncident::CLAIM_NONE,
        'reported_by' => $this->salesman->id,
    ]);
    expect($incident->type)->toBe(TripIncident::TYPE_BREAKDOWN);

    $decl = CreditSaleDeclaration::query()->create([
        'branch_id' => $this->sha->id,
        'trip_id' => $trip->id,
        'customer_id' => $this->customer->id,
        'lines' => [['product_id' => $this->cokeRgbId, 'qty_cases' => 10]],
        'goods_value' => '7650.00',
        'deposit_value' => '3900.00',
        'empties_credit_value' => '2340.00',
        'net_amount' => '9210.00',
        'empties_returned_by_customer' => [['returnable_item_id' => $this->crateItemId, 'qty' => 6]],
        'supporting_invoice_no' => 'MANUAL-CR-01',
    ]);
    expect($decl->net_amount)->toBe('9210.00');

    DeliveryOrder::query()->create([
        'branch_id' => $this->sha->id,
        'trip_id' => $trip->id,
        'customer_id' => $this->customer->id,
        'lines' => [['product_id' => $this->cokeRgbId, 'qty_cases' => 5]],
        'drop_sequence' => 1,
        'status' => DeliveryOrder::STATUS_PLANNED,
    ]);

    $settlement = TripSettlement::query()->create([
        'settlement_no' => 'VS-SHA-2026-000001',
        'branch_id' => $this->sha->id,
        'trip_id' => $trip->id,
        'expected_values_snapshot' => ['expected_cash' => '50000.00'],
        'counted_cash' => '50000.00',
        'counted_bank' => '0.00',
        'variances' => ['cash_variance' => '0.00'],
        'status' => TripSettlement::STATUS_DRAFT,
    ]);

    // Posted settlement is immutable
    $settlement->post($this->salesman);
    expect(fn () => $settlement->update(['counted_cash' => '1.00']))->toThrow(ImmutableDocumentException::class);

    // Branch isolation: switching to Kofele hides all Shashemene van records
    app(BranchContextContract::class)->setBranch($this->kof->id);
    expect(Trip::query()->count())->toBe(0);
    expect(TripBreakage::query()->count())->toBe(0);
    expect(TripExpense::query()->count())->toBe(0);
    expect(TripIncident::query()->count())->toBe(0);
    expect(TripSettlement::query()->count())->toBe(0);
    expect(CreditSaleDeclaration::query()->count())->toBe(0);
    expect(DeliveryOrder::query()->count())->toBe(0);
});
