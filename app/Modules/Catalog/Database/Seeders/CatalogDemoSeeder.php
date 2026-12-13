<?php

namespace App\Modules\Catalog\Database\Seeders;

use App\Models\User;
use App\Modules\Catalog\Contracts\LandedCostCalculatorContract;
use App\Modules\Catalog\Models\ExciseClass;
use App\Modules\Catalog\Models\PriceComponent;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\PriceListItem;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductCategory;
use App\Modules\Catalog\Models\ReturnableDeposit;
use App\Modules\Catalog\Models\ReturnableItem;
use App\Modules\Catalog\Models\ReturnableLink;
use App\Support\Rounding;
use Illuminate\Database\Seeder;

/**
 * Seeds demo OCCD SKUs, returnables, deposits, approved price components, and computed price lists.
 * Never copies known bad master prices (e.g. 682.04); all selling prices are computed from components.
 */
class CatalogDemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(ExciseClassSeeder::class);

        $approver = User::query()->first() ?? User::factory()->create([
            'name' => 'Catalog Seeder Admin',
            'username' => 'catalog.admin',
            'email' => 'catalog.admin@hboccd.local',
        ]);

        /** @var ProductCategory $fullGoods */
        $fullGoods = ProductCategory::query()->firstOrCreate(
            ['name' => 'Full Goods'],
            ['type' => ProductCategory::TYPE_FULL_GOODS],
        );

        /** @var ProductCategory $emptyGoods */
        $emptyGoods = ProductCategory::query()->firstOrCreate(
            ['name' => 'Empty Goods'],
            ['type' => ProductCategory::TYPE_EMPTY_GOODS],
        );

        ProductCategory::query()->firstOrCreate(
            ['name' => 'Returnable Packaging'],
            ['type' => ProductCategory::TYPE_RETURNABLE_ITEM],
        );

        $softDrink = ExciseClass::query()->where('code', ExciseClass::CODE_SOFT_DRINK)->firstOrFail();
        $carbonatedWater = ExciseClass::query()->where('code', ExciseClass::CODE_CARBONATED_WATER)->firstOrFail();
        $noneExcise = ExciseClass::query()->where('code', ExciseClass::CODE_NONE)->firstOrFail();

        // Returnable items & deposits (bottle, crate, pallet)
        $bottle = ReturnableItem::query()->firstOrCreate(
            ['code' => 'BTL-300'],
            ['name' => '300ml Returnable Glass Bottle', 'type' => ReturnableItem::TYPE_BOTTLE],
        );
        $crate = ReturnableItem::query()->firstOrCreate(
            ['code' => 'CRT-24'],
            ['name' => '24-Slot Plastic Crate', 'type' => ReturnableItem::TYPE_CRATE],
        );
        $pallet = ReturnableItem::query()->firstOrCreate(
            ['code' => 'PLT-STD'],
            ['name' => 'Standard Wooden Pallet', 'type' => ReturnableItem::TYPE_PALLET],
        );

        foreach ([
            [$bottle->id, '10.00'],
            [$crate->id, '150.00'],
            [$pallet->id, '1200.00'],
        ] as [$itemId, $amount]) {
            ReturnableDeposit::query()->firstOrCreate(
                ['returnable_item_id' => $itemId, 'effective_from' => '2026-01-01'],
                ['deposit_amount' => $amount, 'vat_treatment' => ReturnableDeposit::VAT_NONE, 'effective_to' => null],
            );
        }

        // Empty case SKU
        /** @var Product $emptyCase */
        $emptyCase = Product::query()->firstOrCreate(
            ['code' => 'EMP-300-CR-24RB'],
            [
                'name' => 'Empty Case 300ml CR 24RB',
                'brand' => 'Coca-Cola',
                'category_id' => $emptyGoods->id,
                'pack_size' => '300ml',
                'units_per_case' => 24,
                'uom' => 'case',
                'weight_kg' => '8.500',
                'is_returnable' => false,
                'excise_class_id' => $noneExcise->id,
                'shelf_life_days' => 3650,
                'min_remaining_shelf_life_days' => 0,
                'status' => 'active',
            ],
        );

        $skus = [
            [
                'code' => 'COKE-300-CR-24RB',
                'name' => 'Coke 300ml CR 24RB',
                'brand' => 'Coca-Cola',
                'pack_size' => '300ml',
                'units_per_case' => 24,
                'uom' => 'case',
                'weight_kg' => '14.500',
                'is_returnable' => true,
                'excise_class_id' => $softDrink->id,
                'shelf_life_days' => 270,
                'min_remaining_shelf_life_days' => 30,
                'bottler_unit_price' => '434.4348',
                'service_charge_per_case' => '70.00',
            ],
            [
                'code' => 'FANTA-300-CR-24RB',
                'name' => 'Fanta 300ml CR 24RB',
                'brand' => 'Fanta',
                'pack_size' => '300ml',
                'units_per_case' => 24,
                'uom' => 'case',
                'weight_kg' => '14.500',
                'is_returnable' => true,
                'excise_class_id' => $softDrink->id,
                'shelf_life_days' => 270,
                'min_remaining_shelf_life_days' => 30,
                'bottler_unit_price' => '434.4348',
                'service_charge_per_case' => '70.00',
            ],
            [
                'code' => 'COKEZERO-300-CR-24RB',
                'name' => 'Coke Zero 300ml CR 24RB',
                'brand' => 'Coca-Cola Zero',
                'pack_size' => '300ml',
                'units_per_case' => 24,
                'uom' => 'case',
                'weight_kg' => '14.500',
                'is_returnable' => true,
                'excise_class_id' => $softDrink->id,
                'shelf_life_days' => 270,
                'min_remaining_shelf_life_days' => 30,
                'bottler_unit_price' => '434.4348',
                'service_charge_per_case' => '70.00',
            ],
            [
                'code' => 'AMBO-330-CR-24RB',
                'name' => 'Ambo Carbonated Water 330ml CR 24RB',
                'brand' => 'Ambo',
                'pack_size' => '330ml',
                'units_per_case' => 24,
                'uom' => 'case',
                'weight_kg' => '15.000',
                'is_returnable' => true,
                'excise_class_id' => $carbonatedWater->id,
                'shelf_life_days' => 365,
                'min_remaining_shelf_life_days' => 30,
                'bottler_unit_price' => '340.0000',
                'service_charge_per_case' => '55.00',
            ],
            [
                'code' => 'COKE-500-PET-12',
                'name' => 'Coke 500ml PET 12 Pack',
                'brand' => 'Coca-Cola',
                'pack_size' => '500ml',
                'units_per_case' => 12,
                'uom' => 'pack',
                'weight_kg' => '6.500',
                'is_returnable' => false,
                'excise_class_id' => $softDrink->id,
                'shelf_life_days' => 180,
                'min_remaining_shelf_life_days' => 30,
                'bottler_unit_price' => '390.0000',
                'service_charge_per_case' => '45.00',
            ],
        ];

        /** @var PriceList $standardList */
        $standardList = PriceList::query()->firstOrCreate(
            ['name' => 'Standard Depot Price List'],
            ['channel' => PriceList::CHANNEL_STANDARD, 'tier_code' => null, 'is_active' => true],
        );

        /** @var PriceList $vanList */
        $vanList = PriceList::query()->firstOrCreate(
            ['name' => 'Van Sales Price List'],
            ['channel' => PriceList::CHANNEL_VAN, 'tier_code' => null, 'is_active' => true],
        );

        $landedCalculator = app(LandedCostCalculatorContract::class);

        foreach ($skus as $sku) {
            /** @var Product $product */
            $product = Product::query()->firstOrCreate(
                ['code' => $sku['code']],
                [
                    'name' => $sku['name'],
                    'brand' => $sku['brand'],
                    'category_id' => $fullGoods->id,
                    'pack_size' => $sku['pack_size'],
                    'units_per_case' => $sku['units_per_case'],
                    'uom' => $sku['uom'],
                    'weight_kg' => $sku['weight_kg'],
                    'is_returnable' => $sku['is_returnable'],
                    'excise_class_id' => $sku['excise_class_id'],
                    'shelf_life_days' => $sku['shelf_life_days'],
                    'min_remaining_shelf_life_days' => $sku['min_remaining_shelf_life_days'],
                    'status' => 'active',
                ],
            );

            PriceComponent::query()->firstOrCreate(
                ['product_id' => $product->id, 'effective_from' => '2026-01-01'],
                [
                    'bottler_unit_price' => $sku['bottler_unit_price'],
                    'service_charge_per_case' => $sku['service_charge_per_case'],
                    'effective_to' => null,
                    'proposed_by' => $approver->id,
                    'approved_by' => $approver->id,
                ],
            );

            if ($sku['is_returnable']) {
                ReturnableLink::query()->firstOrCreate(
                    ['product_id' => $product->id, 'returnable_item_id' => $bottle->id],
                    ['qty_per_case' => 24, 'empty_case_product_id' => $emptyCase->id],
                );
                ReturnableLink::query()->firstOrCreate(
                    ['product_id' => $product->id, 'returnable_item_id' => $crate->id],
                    ['qty_per_case' => 1, 'empty_case_product_id' => $emptyCase->id],
                );
            }

            // Compute selling prices directly from landed cost components (Decision D6)
            $landed = $landedCalculator->forProduct($product, '2026-01-01');
            $standardPreVat = Rounding::unitPrice($landed->costExVat->plus('25.00'));
            $vanPreVat = Rounding::unitPrice($landed->costExVat->plus('35.00'));

            PriceListItem::query()->firstOrCreate(
                [
                    'price_list_id' => $standardList->id,
                    'product_id' => $product->id,
                    'min_qty_cases' => 1,
                    'effective_from' => '2026-01-01',
                ],
                [
                    'price_pre_vat' => (string) $standardPreVat,
                    'effective_to' => null,
                    'proposed_by' => $approver->id,
                    'approved_by' => $approver->id,
                ],
            );

            PriceListItem::query()->firstOrCreate(
                [
                    'price_list_id' => $vanList->id,
                    'product_id' => $product->id,
                    'min_qty_cases' => 1,
                    'effective_from' => '2026-01-01',
                ],
                [
                    'price_pre_vat' => (string) $vanPreVat,
                    'effective_to' => null,
                    'proposed_by' => $approver->id,
                    'approved_by' => $approver->id,
                ],
            );
        }
    }
}
