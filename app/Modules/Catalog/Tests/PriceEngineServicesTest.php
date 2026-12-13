<?php

use App\Models\User;
use App\Modules\Catalog\Contracts\DepositResolverContract;
use App\Modules\Catalog\Contracts\LandedCostCalculatorContract;
use App\Modules\Catalog\Contracts\PriceResolverContract;
use App\Modules\Catalog\Contracts\PromotionApplier;
use App\Modules\Catalog\Contracts\SupplierInvoiceCalculatorContract;
use App\Modules\Catalog\Database\Seeders\ExciseClassSeeder;
use App\Modules\Catalog\DTOs\SupplierInvoiceLineInput;
use App\Modules\Catalog\Models\ExciseClass;
use App\Modules\Catalog\Models\PriceComponent;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\PriceListItem;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductCategory;
use App\Modules\Catalog\Models\ReturnableDeposit;
use App\Modules\Catalog\Models\ReturnableItem;
use App\Modules\Catalog\Models\ReturnableLink;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->seed([
        SettingsSeeder::class,
        ExciseClassSeeder::class,
    ]);
});

it('calculates landed cost and shelf price incl VAT accurately for soft drinks and carbonated mineral water', function (): void {
    $approver = User::factory()->create();
    $cat = ProductCategory::query()->create(['name' => 'Full Goods', 'type' => ProductCategory::TYPE_FULL_GOODS]);
    $softDrink = ExciseClass::query()->where('code', ExciseClass::CODE_SOFT_DRINK)->firstOrFail();
    $water = ExciseClass::query()->where('code', ExciseClass::CODE_CARBONATED_WATER)->firstOrFail();

    $coke = Product::query()->create([
        'code' => 'COKE-300',
        'name' => 'Coca-Cola 300ml RGB',
        'brand' => 'Coca-Cola',
        'category_id' => $cat->id,
        'pack_size' => '300ml',
        'units_per_case' => 24,
        'uom' => 'case',
        'is_returnable' => true,
        'excise_class_id' => $softDrink->id,
        'shelf_life_days' => 270,
        'min_remaining_shelf_life_days' => 30,
        'status' => 'active',
    ]);

    PriceComponent::query()->create([
        'product_id' => $coke->id,
        'bottler_unit_price' => '400.0000',
        'service_charge_per_case' => '20.00',
        'effective_from' => '2026-01-01',
        'approved_by' => $approver->id,
    ]);

    $ambo = Product::query()->create([
        'code' => 'AMBO-330',
        'name' => 'Ambo Sparkling Water 330ml',
        'brand' => 'Ambo',
        'category_id' => $cat->id,
        'pack_size' => '330ml',
        'units_per_case' => 24,
        'uom' => 'case',
        'is_returnable' => true,
        'excise_class_id' => $water->id,
        'shelf_life_days' => 365,
        'min_remaining_shelf_life_days' => 30,
        'status' => 'active',
    ]);

    PriceComponent::query()->create([
        'product_id' => $ambo->id,
        'bottler_unit_price' => '300.0000',
        'service_charge_per_case' => '15.00',
        'effective_from' => '2026-01-01',
        'approved_by' => $approver->id,
    ]);

    $calculator = app(LandedCostCalculatorContract::class);

    // Coke: 400 + 25%(100) + 20 = 520.00 ex-VAT; 15% VAT = 78.00; shelf = 598.00
    $cokeCost = $calculator->forProduct($coke, '2026-06-01');
    expect((string) $cokeCost->bottlerPrice)->toBe('400.0000')
        ->and((string) $cokeCost->excise)->toBe('100.00')
        ->and((string) $cokeCost->serviceCharge)->toBe('20.00')
        ->and((string) $cokeCost->costExVat)->toBe('520.00')
        ->and((string) $cokeCost->vat)->toBe('78.00')
        ->and((string) $cokeCost->shelfPriceInclVat)->toBe('598.00');

    // Ambo: 300 + 10%(30) + 15 = 345.00 ex-VAT; 15% VAT = 51.75; shelf = 396.75
    $amboCost = $calculator->forProduct($ambo, '2026-06-01');
    expect((string) $amboCost->excise)->toBe('30.00')
        ->and((string) $amboCost->costExVat)->toBe('345.00')
        ->and((string) $amboCost->vat)->toBe('51.75')
        ->and((string) $amboCost->shelfPriceInclVat)->toBe('396.75');
});

it('reproduces the exact A-H bottler invoice formula, honours bottler line totals, and reports differences', function (): void {
    $approver = User::factory()->create();
    $cat = ProductCategory::query()->create(['name' => 'Full Goods', 'type' => ProductCategory::TYPE_FULL_GOODS]);
    $softDrink = ExciseClass::query()->where('code', ExciseClass::CODE_SOFT_DRINK)->firstOrFail();
    $water = ExciseClass::query()->where('code', ExciseClass::CODE_CARBONATED_WATER)->firstOrFail();

    $coke = Product::query()->create([
        'code' => 'COKE-300',
        'name' => 'Coca-Cola 300ml',
        'brand' => 'Coca-Cola',
        'category_id' => $cat->id,
        'pack_size' => '300ml',
        'units_per_case' => 24,
        'uom' => 'case',
        'is_returnable' => true,
        'excise_class_id' => $softDrink->id,
        'shelf_life_days' => 270,
        'min_remaining_shelf_life_days' => 30,
        'status' => 'active',
    ]);

    $ambo = Product::query()->create([
        'code' => 'AMBO-330',
        'name' => 'Ambo 330ml',
        'brand' => 'Ambo',
        'category_id' => $cat->id,
        'pack_size' => '330ml',
        'units_per_case' => 24,
        'uom' => 'case',
        'is_returnable' => true,
        'excise_class_id' => $water->id,
        'shelf_life_days' => 365,
        'min_remaining_shelf_life_days' => 30,
        'status' => 'active',
    ]);

    PriceComponent::query()->create([
        'product_id' => $coke->id,
        'bottler_unit_price' => '412.3456',
        'service_charge_per_case' => '18.50',
        'effective_from' => '2026-01-01',
        'approved_by' => $approver->id,
    ]);

    PriceComponent::query()->create([
        'product_id' => $ambo->id,
        'bottler_unit_price' => '285.1250',
        'service_charge_per_case' => '12.00',
        'effective_from' => '2026-01-01',
        'approved_by' => $approver->id,
    ]);

    $calculator = app(SupplierInvoiceCalculatorContract::class);

    // Line 1: 100 * 412.3456 = 41234.56; bottler typed 41235.00 (+0.44 diff)
    // Line 2: 50 * 285.1250 = 14256.25
    // A = 41235.00 + 14256.25 = 55491.25
    // B = 25% * 41235.00 = 10308.75
    // C = 10% * 14256.25 = 1425.625 -> 1425.63 (half-up)
    // D = (100 * 18.50) + (50 * 12.00) = 1850.00 + 600.00 = 2450.00 (no excise!)
    // E = 55491.25 + 10308.75 + 1425.63 + 2450.00 = 69675.63
    // F = 15% * 69675.63 = 10451.3445 -> 10451.34
    // G = 69675.63 + 10451.34 = 80126.97
    // H = 3% * (55491.25 + 2450.00) = 3% * 57941.25 = 1738.2375 -> 1738.24
    // Payable = 80126.97 - 1738.24 = 78388.73
    $result = $calculator->calculate([
        new SupplierInvoiceLineInput($coke, 100, bottlerLineTotal: '41235.00'),
        new SupplierInvoiceLineInput($ambo, 50),
    ], [
        'date' => '2026-06-01',
        'bottler_totals' => [
            'payable' => '78388.70',
        ],
    ]);

    expect((string) $result->a)->toBe('55491.25')
        ->and((string) $result->b)->toBe('10308.75')
        ->and((string) $result->c)->toBe('1425.63')
        ->and((string) $result->d)->toBe('2450.00')
        ->and((string) $result->e)->toBe('69675.63')
        ->and((string) $result->f)->toBe('10451.34')
        ->and((string) $result->g)->toBe('80126.97')
        ->and((string) $result->h)->toBe('1738.24')
        ->and((string) $result->payable)->toBe('78388.73')
        ->and((string) $result->lines[0]->lineTotalDifference)->toBe('0.44')
        ->and((string) $result->differences['lines'])->toBe('0.44')
        ->and((string) $result->differences['payable'])->toBe('0.03');
});

it('resolves prices by priority (customer tier > qty tier > standard; van uses van list), flags below-cost, and runs PromotionApplier', function (): void {
    $approver = User::factory()->create();
    $cat = ProductCategory::query()->create(['name' => 'Full Goods', 'type' => ProductCategory::TYPE_FULL_GOODS]);
    $softDrink = ExciseClass::query()->where('code', ExciseClass::CODE_SOFT_DRINK)->firstOrFail();

    $coke = Product::query()->create([
        'code' => 'COKE-300',
        'name' => 'Coca-Cola 300ml',
        'brand' => 'Coca-Cola',
        'category_id' => $cat->id,
        'pack_size' => '300ml',
        'units_per_case' => 24,
        'uom' => 'case',
        'is_returnable' => true,
        'excise_class_id' => $softDrink->id,
        'shelf_life_days' => 270,
        'min_remaining_shelf_life_days' => 30,
        'status' => 'active',
    ]);

    // Landed cost ex-VAT = 400 + 100 + 20 = 520.00
    PriceComponent::query()->create([
        'product_id' => $coke->id,
        'bottler_unit_price' => '400.0000',
        'service_charge_per_case' => '20.00',
        'effective_from' => '2026-01-01',
        'approved_by' => $approver->id,
    ]);

    $std = PriceList::query()->create(['name' => 'Standard', 'channel' => PriceList::CHANNEL_STANDARD, 'is_active' => true]);
    $van = PriceList::query()->create(['name' => 'Van List', 'channel' => PriceList::CHANNEL_VAN, 'is_active' => true]);
    $vip = PriceList::query()->create(['name' => 'VIP Tier', 'channel' => PriceList::CHANNEL_TIER, 'tier_code' => 'VIP', 'is_active' => true]);

    PriceListItem::query()->create(['price_list_id' => $std->id, 'product_id' => $coke->id, 'min_qty_cases' => 1, 'price_pre_vat' => '600.0000', 'effective_from' => '2026-01-01', 'approved_by' => $approver->id]);
    PriceListItem::query()->create(['price_list_id' => $std->id, 'product_id' => $coke->id, 'min_qty_cases' => 50, 'price_pre_vat' => '560.0000', 'effective_from' => '2026-01-01', 'approved_by' => $approver->id]);
    PriceListItem::query()->create(['price_list_id' => $van->id, 'product_id' => $coke->id, 'min_qty_cases' => 1, 'price_pre_vat' => '610.0000', 'effective_from' => '2026-01-01', 'approved_by' => $approver->id]);
    PriceListItem::query()->create(['price_list_id' => $vip->id, 'product_id' => $coke->id, 'min_qty_cases' => 1, 'price_pre_vat' => '500.0000', 'effective_from' => '2026-01-01', 'approved_by' => $approver->id]);

    $resolver = app(PriceResolverContract::class);
    $vipCustomer = (object) ['tier_code' => 'VIP'];

    // Standard base price (qty 10)
    $r1 = $resolver->resolve($coke, null, 10, PriceList::CHANNEL_STANDARD, '2026-06-01');
    expect($r1->tierUsed)->toBe('standard')
        ->and((string) $r1->pricePreVat)->toBe('600.0000')
        ->and((string) $r1->vat)->toBe('90.00')
        ->and((string) $r1->priceInclVat)->toBe('690.00')
        ->and($r1->isBelowCost)->toBeFalse();

    // Quantity tier (qty 50 -> 560)
    $r2 = $resolver->resolve($coke, null, 50, PriceList::CHANNEL_STANDARD, '2026-06-01');
    expect($r2->tierUsed)->toBe('qty_tier:50+')
        ->and((string) $r2->pricePreVat)->toBe('560.0000');

    // Customer fixed tier beats quantity tier and flags below-cost (500 < 520 landed cost)
    $r3 = $resolver->resolve($coke, $vipCustomer, 50, PriceList::CHANNEL_STANDARD, '2026-06-01');
    expect($r3->tierUsed)->toBe('customer_tier:VIP')
        ->and((string) $r3->pricePreVat)->toBe('500.0000')
        ->and($r3->isBelowCost)->toBeTrue();

    // Van channel always uses van list even for VIP customer
    $r4 = $resolver->resolve($coke, $vipCustomer, 50, PriceList::CHANNEL_VAN, '2026-06-01');
    expect($r4->tierUsed)->toBe('van')
        ->and((string) $r4->pricePreVat)->toBe('610.0000');

    // Extension hook: PromotionApplier clamps to >= 0.0000
    app()->instance(PromotionApplier::class, new class implements PromotionApplier
    {
        public function apply(Product $product, ?object $customer, int $qtyCases, string $channel, BigDecimal $pricePreVat, CarbonImmutable $date): BigDecimal
        {
            return BigDecimal::of('9999.00');
        }
    });

    $r5 = app(PriceResolverContract::class)->resolve($coke, null, 1, PriceList::CHANNEL_STANDARD, '2026-06-01');
    expect((string) $r5->pricePreVat)->toBe('0.0000')
        ->and($r5->isBelowCost)->toBeTrue();
});

it('sums linked returnable deposits per case respecting inclusive, exclusive, and none VAT treatments', function (): void {
    $cat = ProductCategory::query()->create(['name' => 'Full Goods', 'type' => ProductCategory::TYPE_FULL_GOODS]);
    $softDrink = ExciseClass::query()->where('code', ExciseClass::CODE_SOFT_DRINK)->firstOrFail();

    $rgb = Product::query()->create([
        'code' => 'COKE-RGB-300',
        'name' => 'Coca-Cola 300ml RGB',
        'brand' => 'Coca-Cola',
        'category_id' => $cat->id,
        'pack_size' => '300ml',
        'units_per_case' => 24,
        'uom' => 'case',
        'is_returnable' => true,
        'excise_class_id' => $softDrink->id,
        'shelf_life_days' => 270,
        'min_remaining_shelf_life_days' => 30,
        'status' => 'active',
    ]);

    $pet = Product::query()->create([
        'code' => 'COKE-PET-500',
        'name' => 'Coca-Cola 500ml PET',
        'brand' => 'Coca-Cola',
        'category_id' => $cat->id,
        'pack_size' => '500ml',
        'units_per_case' => 12,
        'uom' => 'pack',
        'is_returnable' => false,
        'excise_class_id' => $softDrink->id,
        'shelf_life_days' => 180,
        'min_remaining_shelf_life_days' => 30,
        'status' => 'active',
    ]);

    $bottle = ReturnableItem::query()->create(['code' => 'BTL-300', 'name' => '300ml Glass Bottle', 'type' => ReturnableItem::TYPE_BOTTLE]);
    $crate = ReturnableItem::query()->create(['code' => 'CRT-24', 'name' => '24-Slot Crate', 'type' => ReturnableItem::TYPE_CRATE]);

    // 24 bottles @ 10.00 (VAT none) = 240.00 gross
    ReturnableDeposit::query()->create([
        'returnable_item_id' => $bottle->id,
        'deposit_amount' => '10.00',
        'vat_treatment' => ReturnableDeposit::VAT_NONE,
        'effective_from' => '2026-01-01',
    ]);

    // 1 crate @ 100.00 (VAT exclusive @ 15%) = 100.00 net + 15.00 VAT = 115.00 gross
    ReturnableDeposit::query()->create([
        'returnable_item_id' => $crate->id,
        'deposit_amount' => '100.00',
        'vat_treatment' => ReturnableDeposit::VAT_EXCLUSIVE,
        'effective_from' => '2026-01-01',
    ]);

    ReturnableLink::query()->create(['product_id' => $rgb->id, 'returnable_item_id' => $bottle->id, 'qty_per_case' => 24]);
    ReturnableLink::query()->create(['product_id' => $rgb->id, 'returnable_item_id' => $crate->id, 'qty_per_case' => 1]);

    $resolver = app(DepositResolverContract::class);

    $rgbDeposit = $resolver->forCase($rgb, '2026-06-01');
    expect($rgbDeposit->items)->toHaveCount(2)
        ->and((string) $rgbDeposit->netTotal)->toBe('340.00')
        ->and((string) $rgbDeposit->vatTotal)->toBe('15.00')
        ->and((string) $rgbDeposit->grossTotal)->toBe('355.00');

    // PET has zero deposit
    $petDeposit = $resolver->forCase($pet, '2026-06-01');
    expect($petDeposit->items)->toBe([])
        ->and((string) $petDeposit->grossTotal)->toBe('0.00');
});
