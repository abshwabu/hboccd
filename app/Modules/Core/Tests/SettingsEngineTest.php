<?php

use App\Models\User;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Core\Filament\Pages\SettingsPage;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Services\AccessService;
use App\Modules\Core\Services\SettingRegistry;
use App\Modules\Core\Services\Settings;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        RolesAndPermissionsSeeder::class,
        SettingsSeeder::class,
    ]);
});

it('seeds all required baseline setting definitions with exact defaults', function (): void {
    expect(Settings::get('vat_rate'))->toBe('15')
        ->and(Settings::get('withholding_rate'))->toBe('3')
        ->and(Settings::get('excise_soft_drink'))->toBe('25')
        ->and(Settings::get('excise_carbonated_water'))->toBe('10')
        ->and(Settings::get('grn_post_deadline_hours'))->toBe(4)
        ->and(Settings::get('near_expiry_days'))->toBe([30, 15])
        ->and(Settings::get('returns_window_hours'))->toBe(48)
        ->and(Settings::get('empties_variance_pct'))->toBe('1')
        ->and(Settings::get('stock_count_accuracy_target'))->toBe('99')
        ->and(Settings::get('breakage_target_pct'))->toBe('0.5')
        ->and(Settings::get('fefo_target_pct'))->toBe('100')
        ->and(Settings::get('session_timeout_minutes'))->toBe(120)
        ->and(Settings::get('large_order_value'))->toBeNull()
        ->and(Settings::get('adjustment_gm_limit'))->toBeNull()
        ->and(Settings::get('van_daily_expense_cap'))->toBeNull()
        ->and(Settings::get('van_cash_limit'))->toBeNull()
        ->and(Settings::get('interbranch_transfers_enabled'))->toBeFalse()
        ->and(Settings::get('damaged_empties_credit_mode'))->toBe('none')
        ->and(Settings::get('tolerance_receiving'))->toBeNull()
        ->and(Settings::get('tolerance_count'))->toBeNull()
        ->and(Settings::get('tolerance_van_stock'))->toBeNull()
        ->and(Settings::get('tolerance_van_cash'))->toBeNull()
        ->and(Settings::get('tolerance_empties'))->toBeNull()
        ->and(Settings::get('tolerance_price_difference'))->toBeNull();
});

it('resolves effective-dated settings with branch overrides taking precedence over global values', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    $kof = Branch::query()->where('code', 'KOF')->firstOrFail();
    $actor = User::factory()->create();

    // Global change effective 2026-01-01 and again 2026-06-01
    Settings::set('returns_window_hours', 72, null, '2026-01-01', $actor->id);
    Settings::set('returns_window_hours', 24, null, '2026-06-01', $actor->id);

    // SHA branch override effective 2026-03-01
    Settings::set('returns_window_hours', 36, $sha->id, '2026-03-01', $actor->id);

    expect(Settings::get('returns_window_hours', $kof->id, '2025-12-31'))->toBe(48)
        ->and(Settings::get('returns_window_hours', $kof->id, '2026-02-15'))->toBe(72)
        ->and(Settings::get('returns_window_hours', $kof->id, '2026-06-15'))->toBe(24)
        ->and(Settings::get('returns_window_hours', $sha->id, '2026-02-15'))->toBe(72)
        ->and(Settings::get('returns_window_hours', $sha->id, '2026-04-01'))->toBe(36)
        ->and(Settings::get('returns_window_hours', $sha->id, '2026-07-01'))->toBe(36);

    // History preserves closed previous period (2026-01-01 to 2026-05-31)
    $history = Settings::history('returns_window_hours');
    expect($history)->toHaveCount(3);

    $closedGlobal = $history->firstWhere('effective_from', CarbonImmutable::parse('2026-01-01'));
    expect($closedGlobal?->effective_to?->toDateString())->toBe('2026-05-31')
        ->and($closedGlobal?->changed_by)->toBe($actor->id);
});

it('validates setting values, rejects branch overrides on global-only settings, and supports module registration', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();

    expect(fn () => Settings::set('vat_rate', '18', $sha->id, '2026-01-01'))
        ->toThrow(InvalidArgumentException::class);

    expect(fn () => Settings::set('damaged_empties_credit_mode', 'invalid_mode', $sha->id, '2026-01-01'))
        ->toThrow(ValidationException::class);

    SettingRegistry::register([
        'key' => 'fleet_max_idle_days',
        'group' => 'fleet',
        'label' => 'Fleet Max Idle Days',
        'type' => 'integer',
        'default' => 7,
        'validation_rules' => ['required', 'integer', 'min:1'],
        'is_branch_scoped' => true,
    ]);
    SettingRegistry::sync();

    expect(Settings::get('fleet_max_idle_days'))->toBe(7);
});

it('exposes the Filament Settings page grouped by area with change history', function (): void {
    $panel = Filament::getPanel('admin');
    expect($panel->getPages())->toContain(SettingsPage::class);

    $owner = User::factory()->create();
    $cashier = User::factory()->create();
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();

    $access = app(AccessService::class);
    $access->assignRole($owner, 'Owner/General Manager', null);
    $access->assignRole($cashier, 'Cashier', $sha->id);

    $this->actingAs($cashier)
        ->get('/admin/settings')
        ->assertForbidden();

    $this->actingAs($owner)
        ->get('/admin/settings')
        ->assertOk()
        ->assertSee('Effective-Dated Settings')
        ->assertSee('VAT Rate (%)')
        ->assertSee('Change History');
});
