<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Parties\Database\Seeders\PartiesReferenceSeeder;
use App\Modules\Purchasing\Contracts\ReplenishmentPromotionProvider;
use App\Modules\Purchasing\Contracts\ReplenishmentSuggesterContract;
use App\Modules\Purchasing\Filament\Pages\ReplenishmentPage;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Warehouse\Contracts\StockServiceContract;
use App\Modules\Warehouse\Database\Seeders\WarehouseLayoutSeeder;
use App\Modules\Warehouse\DTOs\StockDocumentRef;
use App\Modules\Warehouse\DTOs\StockStatus;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Filament\Facades\Filament;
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

it('computes replenishment suggestions from min/max, available+in_transit stock, daily issues, promotions, and urgent flags, and creates a draft PO', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $ownerRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');
    $buyer = User::factory()->create();
    DB::table('role_assignments')->insert([
        'user_id' => $buyer->id,
        'role_id' => $ownerRoleId,
        'branch_id' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $cokeId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $fantaId = (int) DB::table('products')->where('code', 'FANTA-300-CR-24RB')->value('id');
    $amboId = (int) DB::table('products')->where('code', 'AMBO-330-CR-24RB')->value('id');
    $locId = (int) DB::table('locations')->where('branch_id', $shaId)->where('code', 'A-01-1')->value('id');

    // Coke: min 240 (10 cs), max 720 (30 cs). Stock: 120 avail + 48 in_transit = 168 (< 240 -> triggers Below min level).
    // Also issue 240 units over 10-day window = 24.00/day -> 5-day lead = 120 units.
    DB::table('product_branch_levels')->insert([
        ['product_id' => $cokeId, 'branch_id' => $shaId, 'min_level_units' => 240, 'max_level_units' => 720, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $batchId = (int) DB::table('batches')->insertGetId([
        'product_id' => $cokeId,
        'batch_code' => 'REP-COKE-1',
        'expiry_date' => '2027-06-30',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $stock = app(StockServiceContract::class);
    $asOf = CarbonImmutable::parse('2026-06-15');
    $stock->receive($cokeId, $batchId, $locId, 408, StockStatus::AVAILABLE, new StockDocumentRef('grn', 1, 'GRN-1', $buyer->id, null, $asOf->subDays(5)));
    $stock->issue($cokeId, $batchId, $locId, 240, new StockDocumentRef('inv', 2, 'INV-2', $buyer->id, null, $asOf->subDays(2)));
    $stock->changeStatus($cokeId, $batchId, $locId, StockStatus::AVAILABLE, StockStatus::IN_TRANSIT, 48, new StockDocumentRef('trf', 3, 'TRF-3', $buyer->id, null, $asOf->subDay()));

    // Bind a promotion provider adding 240 extra units (10 cases) for Fanta
    app()->instance(ReplenishmentPromotionProvider::class, new class($fantaId) implements ReplenishmentPromotionProvider
    {
        public function __construct(private readonly int $promoProductId) {}

        public function extraUnits(int $productId, int $branchId, CarbonInterface $asOf): int
        {
            return $productId === $this->promoProductId ? 240 : 0;
        }
    });

    // Flag Ambo as manually urgent (15 cases)
    $suggester = app(ReplenishmentSuggesterContract::class);
    $suggester->setUrgentFlag($shaId, $amboId, true, 15, 'Holiday rush', $buyer);

    $suggestions = $suggester->suggestForBranch($shaId, [
        'window_days' => 10,
        'lead_time_days' => 5,
        'as_of' => $asOf,
    ]);

    $byCode = collect($suggestions)->keyBy('productCode');

    // Ambo is urgent -> listed first with 15 cases
    expect($suggestions[0]->productCode)->toBe('AMBO-330-CR-24RB')
        ->and($suggestions[0]->isUrgent)->toBeTrue()
        ->and($suggestions[0]->suggestedCases)->toBe(15)
        ->and($suggestions[0]->reasons)->toContain('Manual urgent flag');

    // Coke: target max(720, 240+120)=720; effectiveStock = 120+48=168; shortage = 552 -> 23 cases
    expect($byCode->has('COKE-300-CR-24RB'))->toBeTrue()
        ->and($byCode['COKE-300-CR-24RB']->availableUnits)->toBe(120)
        ->and($byCode['COKE-300-CR-24RB']->inTransitUnits)->toBe(48)
        ->and((string) $byCode['COKE-300-CR-24RB']->avgDailyIssueUnits)->toBe('24.00')
        ->and($byCode['COKE-300-CR-24RB']->suggestedCases)->toBe(23)
        ->and($byCode['COKE-300-CR-24RB']->reasons)->toContain('Below min level');

    // Fanta: promo demand 240 units -> 10 cases
    expect($byCode->has('FANTA-300-CR-24RB'))->toBeTrue()
        ->and($byCode['FANTA-300-CR-24RB']->suggestedCases)->toBe(10)
        ->and($byCode['FANTA-300-CR-24RB']->reasons)->toContain('Active promotion demand');

    // One-click draft PO creation
    $po = $suggester->createDraftPo($shaId, [
        ['product_id' => $cokeId, 'qty_cases' => 23],
        ['product_id' => $amboId, 'qty_cases' => 15],
    ], $buyer);

    expect($po->po_no)->toStartWith('SHA-PO-')
        ->and($po->status)->toBe(PurchaseOrder::STATUS_DRAFT)
        ->and($po->prepared_by)->toBe($buyer->id)
        ->and($po->lines)->toHaveCount(2)
        ->and($po->lines->firstWhere('product_id', $cokeId)?->unit_price)->toBe('434.4348');

    // Filament ReplenishmentPage discovered & renders
    expect(Filament::getPanel('admin')->getPages())->toContain(ReplenishmentPage::class);
    $this->actingAs($buyer)->withSession(['core.branch_id' => $shaId])
        ->get('/admin/replenishment')
        ->assertOk()
        ->assertSee('Replenishment Suggestions')
        ->assertSee('COKE-300-CR-24RB');
});
