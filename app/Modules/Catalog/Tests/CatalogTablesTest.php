<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\ExciseClassSeeder;
use App\Modules\Catalog\Models\ExciseClass;
use App\Modules\Catalog\Models\PriceComponent;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\PriceListItem;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductBranchLevel;
use App\Modules\Catalog\Models\ProductCategory;
use App\Modules\Catalog\Models\ReturnableDeposit;
use App\Modules\Catalog\Models\ReturnableItem;
use App\Modules\Catalog\Models\ReturnableLink;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        ExciseClassSeeder::class,
    ]);
});

afterEach(function (): void {
    app(BranchContextContract::class)->clear();
});

it('creates all catalog tables and seeds SOFT_DRINK (25%), CARBONATED_WATER (10%), and NONE (0%) excise classes', function (): void {
    $this->seed(ExciseClassSeeder::class);

    foreach ([
        'product_categories',
        'excise_classes',
        'excise_class_rates',
        'products',
        'product_branch_levels',
        'price_components',
        'returnable_items',
        'returnable_deposits',
        'returnable_links',
        'price_lists',
        'price_list_items',
    ] as $table) {
        expect(Schema::hasTable($table))->toBeTrue();
    }

    $softDrink = ExciseClass::query()->where('code', ExciseClass::CODE_SOFT_DRINK)->with('rates')->firstOrFail();
    $water = ExciseClass::query()->where('code', ExciseClass::CODE_CARBONATED_WATER)->with('rates')->firstOrFail();
    $none = ExciseClass::query()->where('code', ExciseClass::CODE_NONE)->with('rates')->firstOrFail();

    expect(ExciseClass::query()->count())->toBe(3)
        ->and((float) $softDrink->rates->first()->rate_pct)->toBe(25.0)
        ->and((float) $water->rates->first()->rate_pct)->toBe(10.0)
        ->and((float) $none->rates->first()->rate_pct)->toBe(0.0);
});

it('enforces that PET non-returnable products cannot have returnable links while RGB returnables can', function (): void {
    $fullGoods = ProductCategory::query()->create(['name' => 'Full Goods', 'type' => ProductCategory::TYPE_FULL_GOODS]);
    $emptyGoods = ProductCategory::query()->create(['name' => 'Empty Goods', 'type' => ProductCategory::TYPE_EMPTY_GOODS]);
    $softDrink = ExciseClass::query()->where('code', ExciseClass::CODE_SOFT_DRINK)->firstOrFail();
    $noneExcise = ExciseClass::query()->where('code', ExciseClass::CODE_NONE)->firstOrFail();

    $pet = Product::query()->create([
        'code' => 'COKE-PET-500',
        'name' => 'Coca-Cola 500ml PET',
        'brand' => 'Coca-Cola',
        'category_id' => $fullGoods->id,
        'pack_size' => '500ml',
        'units_per_case' => 12,
        'uom' => 'pack',
        'weight_kg' => '6.400',
        'is_returnable' => false,
        'excise_class_id' => $softDrink->id,
        'shelf_life_days' => 180,
        'min_remaining_shelf_life_days' => 30,
        'status' => 'active',
    ]);

    $rgb = Product::query()->create([
        'code' => 'COKE-RGB-300',
        'name' => 'Coca-Cola 300ml RGB',
        'brand' => 'Coca-Cola',
        'category_id' => $fullGoods->id,
        'pack_size' => '300ml',
        'units_per_case' => 24,
        'uom' => 'case',
        'weight_kg' => '14.200',
        'is_returnable' => true,
        'excise_class_id' => $softDrink->id,
        'shelf_life_days' => 270,
        'min_remaining_shelf_life_days' => 45,
        'status' => 'active',
    ]);

    $emptyCase = Product::query()->create([
        'code' => 'EMP-RGB-300',
        'name' => 'Empty 300ml RGB Case',
        'brand' => 'Coca-Cola',
        'category_id' => $emptyGoods->id,
        'pack_size' => '300ml',
        'units_per_case' => 24,
        'uom' => 'case',
        'is_returnable' => false,
        'excise_class_id' => $noneExcise->id,
        'shelf_life_days' => 3650,
        'min_remaining_shelf_life_days' => 0,
        'status' => 'active',
    ]);

    $crate = ReturnableItem::query()->create([
        'code' => 'CRATE-24',
        'name' => '24-Slot Plastic Crate',
        'type' => ReturnableItem::TYPE_CRATE,
    ]);

    $deposit = ReturnableDeposit::query()->create([
        'returnable_item_id' => $crate->id,
        'deposit_amount' => '150.00',
        'vat_treatment' => ReturnableDeposit::VAT_NONE,
        'effective_from' => '2026-01-01',
    ]);

    expect(fn () => ReturnableLink::query()->create([
        'product_id' => $pet->id,
        'returnable_item_id' => $crate->id,
        'qty_per_case' => 1,
    ]))->toThrow(DomainException::class);

    $link = ReturnableLink::query()->create([
        'product_id' => $rgb->id,
        'returnable_item_id' => $crate->id,
        'qty_per_case' => 1,
        'empty_case_product_id' => $emptyCase->id,
    ]);

    expect($link->qty_per_case)->toBe(1)
        ->and($link->empty_case_product_id)->toBe($emptyCase->id)
        ->and($deposit->deposit_amount)->toBe('150.00');
});

it('stores exact 4-decimal bottler prices, 2-decimal service charges, price lists, and branch-scoped stock levels', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    $kofId = (int) DB::table('branches')->where('code', 'KOF')->value('id');

    $proposer = User::factory()->create();
    $approver = User::factory()->create();
    $category = ProductCategory::query()->create(['name' => 'Full Goods', 'type' => ProductCategory::TYPE_FULL_GOODS]);
    $softDrink = ExciseClass::query()->where('code', ExciseClass::CODE_SOFT_DRINK)->firstOrFail();

    $product = Product::query()->create([
        'code' => 'SPRITE-RGB-300',
        'name' => 'Sprite 300ml RGB',
        'brand' => 'Sprite',
        'category_id' => $category->id,
        'pack_size' => '300ml',
        'units_per_case' => 24,
        'uom' => 'case',
        'is_returnable' => true,
        'excise_class_id' => $softDrink->id,
        'shelf_life_days' => 270,
        'min_remaining_shelf_life_days' => 30,
        'status' => 'active',
    ]);

    $component = PriceComponent::query()->create([
        'product_id' => $product->id,
        'bottler_unit_price' => '412.3456',
        'service_charge_per_case' => '18.50',
        'effective_from' => '2026-01-01',
        'proposed_by' => $proposer->id,
        'approved_by' => $approver->id,
    ]);

    $priceList = PriceList::query()->create([
        'name' => 'Wholesale Tier A',
        'channel' => PriceList::CHANNEL_TIER,
        'tier_code' => 'TIER_A',
        'is_active' => true,
    ]);

    $item = PriceListItem::query()->create([
        'price_list_id' => $priceList->id,
        'product_id' => $product->id,
        'min_qty_cases' => 50,
        'price_pre_vat' => '545.1250',
        'effective_from' => '2026-01-01',
        'proposed_by' => $proposer->id,
        'approved_by' => $approver->id,
    ]);

    $context = app(BranchContextContract::class);
    $context->setBranch($shaId);
    ProductBranchLevel::query()->create([
        'product_id' => $product->id,
        'min_level_units' => 2400,
        'max_level_units' => 24000,
    ]);

    $context->setBranch($kofId);
    ProductBranchLevel::query()->create([
        'product_id' => $product->id,
        'min_level_units' => 1200,
        'max_level_units' => 12000,
    ]);

    expect($component->bottler_unit_price)->toBe('412.3456')
        ->and($component->service_charge_per_case)->toBe('18.50')
        ->and($item->price_pre_vat)->toBe('545.1250')
        ->and(ProductBranchLevel::query()->value('min_level_units'))->toBe(1200);

    $context->setBranch($shaId);
    expect(ProductBranchLevel::query()->value('min_level_units'))->toBe(2400);
});
