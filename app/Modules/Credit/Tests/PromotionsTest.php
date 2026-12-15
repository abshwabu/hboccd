<?php

use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Credit\Contracts\PromotionEngineContract;
use App\Modules\Credit\Models\Promotion;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([BranchSeeder::class]);
    $this->sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($this->sha->id);
});

test('PromotionEngine selects the single best non-stacking promotion per line and generates zero-price free-case lines that move stock and deposits', function (): void {
    $now = CarbonImmutable::parse('2026-12-15 10:00:00', 'Africa/Addis_Ababa');

    // Promo A: 5% discount on product 10
    Promotion::query()->create([
        'branch_id' => $this->sha->id,
        'name' => '5% Seasonal Discount',
        'starts_at' => $now->subDays(2),
        'ends_at' => $now->addDays(10),
        'rule_type' => Promotion::RULE_PERCENT_DISCOUNT,
        'params' => ['percent' => '5'],
        'product_scope' => [10],
        'customer_scope' => null,
        'priority' => 10,
        'stackable' => false,
        'status' => Promotion::STATUS_ACTIVE,
    ]);

    // Promo B: Buy 10 Get 1 Free on product 10 (~10% benefit for 20 cases -> beats 5% discount!)
    $freePromo = Promotion::query()->create([
        'branch_id' => $this->sha->id,
        'name' => 'Buy 10 Get 1 Free',
        'starts_at' => $now->subDays(2),
        'ends_at' => $now->addDays(10),
        'rule_type' => Promotion::RULE_FREE_CASES,
        'params' => ['buy_cases' => 10, 'free_cases' => 1],
        'product_scope' => [10],
        'customer_scope' => null,
        'priority' => 20,
        'stackable' => false,
        'status' => Promotion::STATUS_ACTIVE,
    ]);

    // Promo C: Fixed price 550.00 on product 20
    $fixedPromo = Promotion::query()->create([
        'branch_id' => $this->sha->id,
        'name' => 'Fixed 550 ETB Promo',
        'starts_at' => $now->subDays(2),
        'ends_at' => $now->addDays(10),
        'rule_type' => Promotion::RULE_FIXED_PRICE,
        'params' => ['fixed_price_pre_vat' => '550.0000'],
        'product_scope' => [20],
        'customer_scope' => null,
        'priority' => 10,
        'stackable' => false,
        'status' => Promotion::STATUS_ACTIVE,
    ]);

    /** @var PromotionEngineContract $engine */
    $engine = app(PromotionEngineContract::class);

    $res = $engine->evaluateLines($this->sha->id, 99, [
        ['product_id' => 10, 'qty_cases' => 20, 'price_pre_vat' => '600.0000'],
        ['product_id' => 20, 'qty_cases' => 5, 'price_pre_vat' => '600.0000'],
    ], $now);

    // Line 1 (product 10, 20 cases): Buy 10 Get 1 Free -> 2 free cases (1200 ETB benefit > 5% = 600 ETB)
    expect($res['line_results'][0]['promotion_id'])->toBe($freePromo->id);
    expect($res['line_results'][0]['free_cases'])->toBe(2);
    expect($res['free_goods_lines'])->toHaveCount(1);
    expect($res['free_goods_lines'][0]['price_pre_vat'])->toBe('0.0000');
    expect($res['free_goods_lines'][0]['moves_stock'])->toBeTrue();
    expect($res['free_goods_lines'][0]['charges_deposit'])->toBeTrue();

    // Line 2 (product 20, 5 cases): Fixed price 550 -> 50.0000 discount/case, 250.00 total
    expect($res['line_results'][1]['promotion_id'])->toBe($fixedPromo->id);
    expect($res['line_results'][1]['discount_per_case_pre_vat'])->toBe('50.0000');
    expect($res['line_results'][1]['total_discount_pre_vat'])->toBe('250.00');

    // Active promotions list visible to van salesmen & cashier
    $active = $engine->activePromotionsFor($this->sha->id, 99, $now);
    expect($active)->toHaveCount(3);
});
