<?php

use App\Models\User;
use App\Modules\Catalog\Contracts\DepositResolverContract;
use App\Modules\Catalog\Contracts\LandedCostCalculatorContract;
use App\Modules\Catalog\Contracts\PriceResolverContract;
use App\Modules\Catalog\Contracts\SupplierInvoiceCalculatorContract;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Catalog\DTOs\SupplierInvoiceLineInput;
use App\Modules\Catalog\Models\ExciseClass;
use App\Modules\Catalog\Models\PriceComponent;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\PriceListItem;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductCategory;
use App\Modules\Catalog\Models\ReturnableItem;
use App\Modules\Catalog\Services\PriceApprovalService;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Support\Rounding;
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

it('computes Coke 300ml shelf price as 705.00 incl VAT and landed cost as 613.04 ex VAT', function (): void {
    $coke = Product::query()->where('code', 'COKE-300-CR-24RB')->firstOrFail();

    // 434.4348 x 1.25 = 543.0435 (excise 108.61); + 70.00 = 613.04 ex VAT; x 1.15 = 705.00 incl VAT
    $cost = app(LandedCostCalculatorContract::class)->forProduct($coke, '2026-06-01');

    expect((string) $cost->bottlerPrice)->toBe('434.4348')
        ->and((string) $cost->excise)->toBe('108.61')
        ->and((string) $cost->serviceCharge)->toBe('70.00')
        ->and((string) $cost->costExVat)->toBe('613.04')
        ->and((string) $cost->vat)->toBe('91.96')
        ->and((string) $cost->shelfPriceInclVat)->toBe('705.00');
});

it('reproduces the exact bottler invoice example (1,650 Coke + 450 Fanta) and reports 4-decimal recomputation difference', function (): void {
    $coke = Product::query()->where('code', 'COKE-300-CR-24RB')->firstOrFail();
    $fanta = Product::query()->where('code', 'FANTA-300-CR-24RB')->firstOrFail();

    $result = app(SupplierInvoiceCalculatorContract::class)->calculate([
        new SupplierInvoiceLineInput($coke, 1650, bottlerLineTotal: '716817.44'),
        new SupplierInvoiceLineInput($fanta, 450, bottlerLineTotal: '195495.67'),
    ], [
        'date' => '2026-06-01',
    ]);

    expect((string) $result->a)->toBe('912313.11')
        ->and((string) $result->b)->toBe('228078.28')
        ->and((string) $result->c)->toBe('0.00')
        ->and((string) $result->d)->toBe('147000.00')
        ->and((string) $result->e)->toBe('1287391.39')
        ->and((string) $result->f)->toBe('193108.71')
        ->and((string) $result->g)->toBe('1480500.10')
        ->and((string) $result->h)->toBe('31779.39')
        ->and((string) $result->payable)->toBe('1448720.71');

    // Recomputed from 4-decimal unit price:
    // 1650 * 434.4348 = 716817.42 (diff +0.02); 450 * 434.4348 = 195495.66 (diff +0.01); total diff = 0.03
    expect((string) $result->lines[0]->recomputedLineTotal)->toBe('716817.42')
        ->and((string) $result->lines[0]->lineTotalDifference)->toBe('0.02')
        ->and((string) $result->lines[1]->recomputedLineTotal)->toBe('195495.66')
        ->and((string) $result->lines[1]->lineTotalDifference)->toBe('0.01')
        ->and((string) $result->differences['lines'])->toBe('0.03');
});

it('applies 10% excise to carbonated mineral water and handles mixed excise classes in a single invoice', function (): void {
    $coke = Product::query()->where('code', 'COKE-300-CR-24RB')->firstOrFail();
    $ambo = Product::query()->where('code', 'AMBO-330-CR-24RB')->firstOrFail();

    // Coke: 100 cases @ 434.4348 = 43443.48 (25% excise = 10860.87), SC = 7000.00
    // Ambo: 200 cases @ 340.0000 = 68000.00 (10% excise = 6800.00), SC = 200 * 55.00 = 11000.00
    // A = 111443.48, B = 10860.87, C = 6800.00, D = 18000.00
    // E = 147104.35, F = 15% * 147104.35 = 22065.6525 -> 22065.65
    // G = 169170.00, H = 3% * (111443.48 + 18000.00) = 3883.3044 -> 3883.30
    // Payable = 165286.70
    $result = app(SupplierInvoiceCalculatorContract::class)->calculate([
        new SupplierInvoiceLineInput($coke, 100),
        new SupplierInvoiceLineInput($ambo, 200),
    ], [
        'date' => '2026-06-01',
    ]);

    expect((string) $result->a)->toBe('111443.48')
        ->and((string) $result->b)->toBe('10860.87')
        ->and((string) $result->c)->toBe('6800.00')
        ->and((string) $result->d)->toBe('18000.00')
        ->and((string) $result->e)->toBe('147104.35')
        ->and((string) $result->f)->toBe('22065.65')
        ->and((string) $result->g)->toBe('169170.00')
        ->and((string) $result->h)->toBe('3883.30')
        ->and((string) $result->payable)->toBe('165286.70');
});

it('resolves price tiers: qty 1-9 uses standard, 10+ uses tier, fixed customer tier wins, and van ignores tiers', function (): void {
    $approver = User::factory()->create();
    $coke = Product::query()->where('code', 'COKE-300-CR-24RB')->firstOrFail();
    $standardList = PriceList::query()->where('channel', PriceList::CHANNEL_STANDARD)->firstOrFail();
    $vanList = PriceList::query()->where('channel', PriceList::CHANNEL_VAN)->firstOrFail();

    // Add 10+ quantity tier on standard list (below standard 613.0435 base)
    PriceListItem::query()->create([
        'price_list_id' => $standardList->id,
        'product_id' => $coke->id,
        'min_qty_cases' => 10,
        'price_pre_vat' => '605.0000',
        'effective_from' => '2026-01-01',
        'proposed_by' => $approver->id,
        'approved_by' => $approver->id,
    ]);

    // Add fixed customer tier list
    $keyAccountList = PriceList::query()->create([
        'name' => 'Key Account Tier',
        'channel' => PriceList::CHANNEL_TIER,
        'tier_code' => 'KEY_ACCOUNT',
        'is_active' => true,
    ]);
    PriceListItem::query()->create([
        'price_list_id' => $keyAccountList->id,
        'product_id' => $coke->id,
        'min_qty_cases' => 1,
        'price_pre_vat' => '595.0000',
        'effective_from' => '2026-01-01',
        'proposed_by' => $approver->id,
        'approved_by' => $approver->id,
    ]);

    // Ensure Van list has distinct price
    $vanItem = PriceListItem::query()
        ->where('price_list_id', $vanList->id)
        ->where('product_id', $coke->id)
        ->firstOrFail();
    $vanPrice = (string) Rounding::unitPrice($vanItem->price_pre_vat);

    $resolver = app(PriceResolverContract::class);
    $keyCustomer = (object) ['tier_code' => 'KEY_ACCOUNT'];

    // Qty 1 and Qty 9 -> standard base
    expect($resolver->resolve($coke, null, 1, PriceList::CHANNEL_STANDARD, '2026-06-01')->tierUsed)->toBe('standard')
        ->and($resolver->resolve($coke, null, 9, PriceList::CHANNEL_STANDARD, '2026-06-01')->tierUsed)->toBe('standard');

    // Qty 10 -> quantity tier
    $tier10 = $resolver->resolve($coke, null, 10, PriceList::CHANNEL_STANDARD, '2026-06-01');
    expect($tier10->tierUsed)->toBe('qty_tier:10+')
        ->and((string) $tier10->pricePreVat)->toBe('605.0000');

    // Fixed customer tier wins over both standard and 10+ quantity tier
    $fixed = $resolver->resolve($coke, $keyCustomer, 25, PriceList::CHANNEL_STANDARD, '2026-06-01');
    expect($fixed->tierUsed)->toBe('customer_tier:KEY_ACCOUNT')
        ->and((string) $fixed->pricePreVat)->toBe('595.0000');

    // Van channel ignores quantity tiers and fixed customer tier
    $van = $resolver->resolve($coke, $keyCustomer, 25, PriceList::CHANNEL_VAN, '2026-06-01');
    expect($van->tierUsed)->toBe('van')
        ->and((string) $van->pricePreVat)->toBe($vanPrice);
});

it('enforces effective dating (future start ignored today) and approval/SoD rules', function (): void {
    $coke = Product::query()->where('code', 'COKE-300-CR-24RB')->firstOrFail();
    $ownerRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');

    $proposer = User::factory()->create();
    $approver = User::factory()->create();
    DB::table('role_assignments')->insert([
        ['user_id' => $proposer->id, 'role_id' => $ownerRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $approver->id, 'role_id' => $ownerRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $approvalService = app(PriceApprovalService::class);
    $landed = app(LandedCostCalculatorContract::class);

    // Future-dated component starting 2027-01-01
    $future = PriceComponent::query()->create([
        'product_id' => $coke->id,
        'bottler_unit_price' => '480.0000',
        'service_charge_per_case' => '75.00',
        'effective_from' => '2027-01-01',
    ]);
    $approvalService->proposePriceComponent($future, $proposer);

    // Unapproved row is ignored even on 2027-02-01
    expect((string) $landed->forProduct($coke, '2027-02-01')->bottlerPrice)->toBe('434.4348');

    // Proposer cannot approve their own proposal (SoD Rule 10)
    expect(fn () => $approvalService->approvePriceComponent($future, $proposer))
        ->toThrow(AuthorizationException::class);

    // Approved by distinct manager
    $approvalService->approvePriceComponent($future, $approver);

    // Does NOT apply before 2027-01-01
    expect((string) $landed->forProduct($coke, '2026-12-31')->bottlerPrice)->toBe('434.4348');
    // Applies on and after 2027-01-01
    expect((string) $landed->forProduct($coke, '2027-01-01')->bottlerPrice)->toBe('480.0000');
});

it('links 24RB returnables to 24 bottles + 1 crate and gives PET zero deposit', function (): void {
    $coke = Product::query()->where('code', 'COKE-300-CR-24RB')->firstOrFail();
    $pet = Product::query()->where('code', 'COKE-500-PET-12')->firstOrFail();

    $deposits = app(DepositResolverContract::class);

    $rgbBreakdown = $deposits->forCase($coke, '2026-06-01');
    expect($rgbBreakdown->items)->toHaveCount(2);

    $byType = collect($rgbBreakdown->items)->keyBy('type');
    expect($byType[ReturnableItem::TYPE_BOTTLE]->qtyPerCase)->toBe(24)
        ->and((string) $byType[ReturnableItem::TYPE_BOTTLE]->grossAmount)->toBe('240.00')
        ->and($byType[ReturnableItem::TYPE_CRATE]->qtyPerCase)->toBe(1)
        ->and((string) $byType[ReturnableItem::TYPE_CRATE]->grossAmount)->toBe('150.00')
        ->and((string) $rgbBreakdown->grossTotal)->toBe('390.00');

    $petBreakdown = $deposits->forCase($pet, '2026-06-01');
    expect($petBreakdown->items)->toBe([])
        ->and((string) $petBreakdown->grossTotal)->toBe('0.00');
});

it('completes the full manager acceptance workflow: create SKU, approve components, compute shelf price and margin, publish approved price list', function (): void {
    $ownerRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');
    $managerA = User::factory()->create();
    $managerB = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $managerA->id, 'role_id' => $ownerRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $managerB->id, 'role_id' => $ownerRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $fullGoodsCategory = ProductCategory::query()->where('type', ProductCategory::TYPE_FULL_GOODS)->firstOrFail();
    $softDrinkClass = ExciseClass::query()->where('code', ExciseClass::CODE_SOFT_DRINK)->firstOrFail();

    // 1. Manager A creates a new SKU
    $sprite = Product::query()->create([
        'code' => 'SPRITE-300-CR-24RB',
        'name' => 'Sprite 300ml CR 24RB',
        'brand' => 'Sprite',
        'category_id' => $fullGoodsCategory->id,
        'pack_size' => '300ml',
        'units_per_case' => 24,
        'uom' => 'case',
        'weight_kg' => '14.500',
        'is_returnable' => true,
        'excise_class_id' => $softDrinkClass->id,
        'shelf_life_days' => 270,
        'min_remaining_shelf_life_days' => 30,
        'status' => 'active',
    ]);

    // 2. Manager A proposes price components; Manager B approves
    $approvalService = app(PriceApprovalService::class);
    $component = PriceComponent::query()->create([
        'product_id' => $sprite->id,
        'bottler_unit_price' => '434.4348',
        'service_charge_per_case' => '70.00',
        'effective_from' => '2026-01-01',
    ]);
    $approvalService->proposePriceComponent($component, $managerA);
    $approvalService->approvePriceComponent($component, $managerB);

    // 3. Manager A proposes selling price on Standard list; Manager B approves
    $standardList = PriceList::query()->where('channel', PriceList::CHANNEL_STANDARD)->firstOrFail();
    $item = PriceListItem::query()->create([
        'price_list_id' => $standardList->id,
        'product_id' => $sprite->id,
        'min_qty_cases' => 1,
        'price_pre_vat' => '674.3400',
        'effective_from' => '2026-01-01',
    ]);
    $approvalService->proposePriceListItem($item, $managerA);
    $approvalService->approvePriceListItem($item, $managerB);

    // 4. Verify shelf price, landed cost, and positive margin
    $landed = app(LandedCostCalculatorContract::class)->forProduct($sprite, '2026-06-01');
    $resolved = app(PriceResolverContract::class)->resolve($sprite, null, 1, PriceList::CHANNEL_STANDARD, '2026-06-01');

    expect((string) $landed->costExVat)->toBe('613.04')
        ->and((string) $landed->shelfPriceInclVat)->toBe('705.00')
        ->and((string) $resolved->landedCostExVat)->toBe('613.04')
        ->and((string) $resolved->pricePreVat)->toBe('674.3400')
        ->and($resolved->isBelowCost)->toBeFalse()
        ->and($resolved->marginPct->isPositive())->toBeTrue();

    // 5. Verify all 5 Catalog admin screens render for the manager
    $this->actingAs($managerA)->get('/admin/product-categories')->assertOk();
    $this->actingAs($managerA)->get('/admin/products')->assertOk()->assertSee('SPRITE-300-CR-24RB');
    $this->actingAs($managerA)->get('/admin/returnable-items')->assertOk();
    $this->actingAs($managerA)->get('/admin/price-components')->assertOk();
    $this->actingAs($managerA)->get('/admin/price-lists')->assertOk();
});
