<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Contracts\DeviationServiceContract;
use App\Modules\Core\Contracts\SettingsContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Parties\Database\Seeders\PartiesReferenceSeeder;
use App\Modules\Purchasing\Contracts\PurchaseOrderServiceContract;
use App\Modules\Purchasing\Contracts\ReplenishmentSuggesterContract;
use App\Modules\Purchasing\Filament\Resources\PurchaseOrderResource;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseOrderEmpty;
use App\Modules\Warehouse\Database\Seeders\WarehouseLayoutSeeder;
use App\Support\Contracts\Printable;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        DocumentSequenceSeeder::class,
        RolesAndPermissionsSeeder::class,
        SettingsSeeder::class,
        CatalogDemoSeeder::class,
        PartiesReferenceSeeder::class,
        WarehouseLayoutSeeder::class,
    ]);
});

it('enforces SoD Rule 1, large_order_value GM approval, price override guard, bottler confirmation, and Printable contract', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $opsRoleId = (int) DB::table('roles')->where('name', 'Operations Manager')->value('id');
    $salesRoleId = (int) DB::table('roles')->where('name', 'Sales Manager')->value('id');
    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');

    $preparer = User::factory()->create(['name' => 'Ops Preparer']);
    $checker = User::factory()->create(['name' => 'Sales Checker']);
    $gm = User::factory()->create(['name' => 'General Manager']);

    DB::table('role_assignments')->insert([
        ['user_id' => $preparer->id, 'role_id' => $opsRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $checker->id, 'role_id' => $salesRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $gm->id, 'role_id' => $gmRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    // Configure large_order_value = 50,000 ETB so a 100-case Coke PO (~70,500 ETB) requires GM approval
    app(SettingsContract::class)->set('large_order_value', '50000.00', $shaId, '2026-01-01', $gm->id);

    $cokeId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $emptyId = (int) DB::table('products')->where('code', 'EMP-300-CR-24RB')->value('id');

    $po = app(ReplenishmentSuggesterContract::class)->createDraftPo($shaId, [
        ['product_id' => $cokeId, 'qty_cases' => 100],
    ], $preparer);

    PurchaseOrderEmpty::query()->create([
        'purchase_order_id' => $po->id,
        'empty_case_product_id' => $emptyId,
        'qty' => 100,
    ]);

    $service = app(PurchaseOrderServiceContract::class);

    // Price override requires approve permission + non-empty reason
    $line = $po->lines->firstOrFail();
    expect(fn () => $service->overrideLinePrice($line, '435.0000', '', $gm))
        ->toThrow(InvalidArgumentException::class);

    // SoD Rule 1: preparer cannot check own PO
    expect(fn () => $service->check($po, $preparer))->toThrow(Exception::class, 'SoD Rule 1');

    // Checker checks -> totals computed & requires_gm_approval flagged true (> 50,000 ETB)
    $po = $service->check($po, $checker);
    expect($po->status)->toBe(PurchaseOrder::STATUS_CHECKED)
        ->and($po->requires_gm_approval)->toBeTrue()
        ->and($po->total_incl_vat)->toBe('70500.00');

    // SoD Rule 1: preparer cannot approve, checker cannot approve
    expect(fn () => $service->approve($po, $preparer))->toThrow(AuthorizationException::class);
    expect(fn () => $service->approve($po, $checker))->toThrow(AuthorizationException::class);

    // GM approves -> sent -> bottler confirmed
    $po = $service->approve($po, $gm);
    expect($po->status)->toBe(PurchaseOrder::STATUS_APPROVED);

    $po = $service->markSent($po, $preparer);
    expect($po->status)->toBe(PurchaseOrder::STATUS_SENT);

    $po = $service->recordBottlerConfirmation($po, [$line->id => 95], '2026-06-20', $preparer, 'EAB-REF-77', 'LOAD-12');
    expect($po->status)->toBe(PurchaseOrder::STATUS_CONFIRMED)
        ->and($po->confirmed_delivery_date?->toDateString())->toBe('2026-06-20')
        ->and($po->lines->first()?->confirmed_cases)->toBe(95);

    // Printable contract
    expect($po)->toBeInstanceOf(Printable::class)
        ->and($po->printTemplate())->toBe('documents::prints.purchase-order')
        ->and($po->toPrintData()['po_no'])->toBe($po->po_no)
        ->and($po->toPrintData()['empties'])->toHaveCount(1);

    // Receiving progress hook transitions confirmed -> partly_received -> received
    $po = $service->recordReceivingProgress($po->id, [$cokeId => 50]);
    expect($po->status)->toBe(PurchaseOrder::STATUS_PARTLY_RECEIVED);
    $po = $service->recordReceivingProgress($po->id, [$cokeId => 45]);
    expect($po->status)->toBe(PurchaseOrder::STATUS_RECEIVED);

    // Filament resource discovered & renders
    expect(Filament::getPanel('admin')->getResources())->toContain(PurchaseOrderResource::class);
    $this->actingAs($gm)->withSession(['core.branch_id' => $shaId])
        ->get('/admin/purchase-orders')
        ->assertOk()
        ->assertSee($po->po_no);
});

it('requires an approved GM Deviation Log entry for unordered receipts (contract for Module 06)', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $opsRoleId = (int) DB::table('roles')->where('name', 'Operations Manager')->value('id');
    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');

    $requester = User::factory()->create();
    $gm = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $requester->id, 'role_id' => $opsRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $gm->id, 'role_id' => $gmRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $dummyGrn = PurchaseOrder::withoutGlobalScopes()->create([
        'branch_id' => $shaId,
        'po_no' => 'DUMMY-GRN-REF',
        'supplier_id' => (int) DB::table('suppliers')->value('id'),
    ]);

    $service = app(PurchaseOrderServiceContract::class);

    // Without deviation -> blocked
    expect(fn () => $service->assertUnorderedReceiptAllowed($shaId, $dummyGrn))
        ->toThrow(Exception::class, 'unordered_receipt');

    // With GM-approved deviation -> allowed
    $deviations = app(DeviationServiceContract::class);
    $dev = $deviations->request('unordered_receipt', 'Emergency direct bottler truck', $dummyGrn, $requester, $shaId);
    $deviations->approve($dev, $gm);

    $service->assertUnorderedReceiptAllowed($shaId, $dummyGrn);
    expect(true)->toBeTrue();
});
