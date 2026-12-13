<?php

use App\Models\User;
use App\Modules\Catalog\Contracts\DepositResolverContract;
use App\Modules\Catalog\Contracts\LandedCostCalculatorContract;
use App\Modules\Catalog\Contracts\PriceResolverContract;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Catalog\Filament\Resources\PriceComponentResource;
use App\Modules\Catalog\Filament\Resources\PriceListResource;
use App\Modules\Catalog\Filament\Resources\ProductCategoryResource;
use App\Modules\Catalog\Filament\Resources\ProductResource;
use App\Modules\Catalog\Filament\Resources\ReturnableItemResource;
use App\Modules\Catalog\Models\PriceComponent;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\PriceListItem;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Services\PriceApprovalService;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        RolesAndPermissionsSeeder::class,
        SettingsSeeder::class,
        CatalogDemoSeeder::class,
    ]);
});

it('seeds demo SKUs and computes Coke 300ml CR 24RB shelf price accurately from components (705.00 ETB)', function (): void {
    $coke = Product::query()->where('code', 'COKE-300-CR-24RB')->firstOrFail();
    $fanta = Product::query()->where('code', 'FANTA-300-CR-24RB')->firstOrFail();
    $cokeZero = Product::query()->where('code', 'COKEZERO-300-CR-24RB')->firstOrFail();
    $ambo = Product::query()->where('code', 'AMBO-330-CR-24RB')->firstOrFail();
    $pet = Product::query()->where('code', 'COKE-500-PET-12')->firstOrFail();
    $empty = Product::query()->where('code', 'EMP-300-CR-24RB')->firstOrFail();

    $landed = app(LandedCostCalculatorContract::class);
    $deposits = app(DepositResolverContract::class);

    // 434.4348 + 25%(108.61) + 70.00 = 613.04 ex-VAT; + 15% VAT (91.96) = 705.00
    $cokeCost = $landed->forProduct($coke, '2026-06-01');
    expect((string) $cokeCost->costExVat)->toBe('613.04')
        ->and((string) $cokeCost->shelfPriceInclVat)->toBe('705.00')
        ->and((string) $landed->forProduct($fanta, '2026-06-01')->shelfPriceInclVat)->toBe('705.00')
        ->and((string) $landed->forProduct($cokeZero, '2026-06-01')->shelfPriceInclVat)->toBe('705.00')
        ->and((string) $landed->forProduct($ambo, '2026-06-01')->excise)->toBe('34.00')
        ->and($pet->is_returnable)->toBeFalse()
        ->and((string) $deposits->forCase($pet, '2026-06-01')->grossTotal)->toBe('0.00')
        ->and((string) $deposits->forCase($coke, '2026-06-01')->grossTotal)->toBe('390.00')
        ->and($empty->code)->toBe('EMP-300-CR-24RB');
});

it('enforces SoD Rule 10 on price component and price list approvals and ignores unapproved rows', function (): void {
    $coke = Product::query()->where('code', 'COKE-300-CR-24RB')->firstOrFail();
    $standardList = PriceList::query()->where('channel', PriceList::CHANNEL_STANDARD)->firstOrFail();
    $ownerRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');

    $proposer = User::factory()->create();
    $approver = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $proposer->id, 'role_id' => $ownerRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $approver->id, 'role_id' => $ownerRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $service = app(PriceApprovalService::class);
    $landed = app(LandedCostCalculatorContract::class);
    $resolver = app(PriceResolverContract::class);

    // Propose a new higher bottler price effective 2026-07-01
    $draftComponent = PriceComponent::query()->create([
        'product_id' => $coke->id,
        'bottler_unit_price' => '500.0000',
        'service_charge_per_case' => '80.00',
        'effective_from' => '2026-07-01',
    ]);
    $service->proposePriceComponent($draftComponent, $proposer);

    // Unapproved component is NOT effective yet (still returns 434.4348)
    expect((string) $landed->forProduct($coke, '2026-07-15')->bottlerPrice)->toBe('434.4348');

    // Proposer cannot self-approve (SoD Rule 10)
    expect(fn () => $service->approvePriceComponent($draftComponent, $proposer))
        ->toThrow(AuthorizationException::class);

    // Distinct approver succeeds -> becomes effective on 2026-07-15
    $service->approvePriceComponent($draftComponent, $approver);
    expect((string) $landed->forProduct($coke, '2026-07-15')->bottlerPrice)->toBe('500.0000')
        ->and((string) $landed->forProduct($coke, '2026-06-15')->bottlerPrice)->toBe('434.4348');

    // Same for PriceListItem
    $draftItem = PriceListItem::query()->create([
        'price_list_id' => $standardList->id,
        'product_id' => $coke->id,
        'min_qty_cases' => 1,
        'price_pre_vat' => '750.0000',
        'effective_from' => '2026-07-01',
    ]);
    $service->proposePriceListItem($draftItem, $proposer);

    expect((string) $resolver->resolve($coke, null, 1, PriceList::CHANNEL_STANDARD, '2026-07-15')->pricePreVat)
        ->not->toBe('750.0000');

    expect(fn () => $service->approvePriceListItem($draftItem, $proposer))
        ->toThrow(AuthorizationException::class);

    $service->approvePriceListItem($draftItem, $approver);

    expect((string) $resolver->resolve($coke, null, 1, PriceList::CHANNEL_STANDARD, '2026-07-15')->pricePreVat)
        ->toBe('750.0000');
});

it('discovers and renders all 5 Catalog Filament resources', function (): void {
    $panel = Filament::getPanel('admin');

    expect($panel->getResources())
        ->toContain(ProductCategoryResource::class)
        ->toContain(ProductResource::class)
        ->toContain(ReturnableItemResource::class)
        ->toContain(PriceComponentResource::class)
        ->toContain(PriceListResource::class);

    $ownerRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');
    $owner = User::factory()->create();
    DB::table('role_assignments')->insert([
        'user_id' => $owner->id,
        'role_id' => $ownerRoleId,
        'branch_id' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($owner)
        ->get('/admin/products')
        ->assertOk()
        ->assertSee('COKE-300-CR-24RB');

    $this->actingAs($owner)
        ->get('/admin/price-components')
        ->assertOk()
        ->assertSee('434.4348');

    $this->actingAs($owner)
        ->get('/admin/price-lists')
        ->assertOk()
        ->assertSee('Standard Depot Price List');
});
