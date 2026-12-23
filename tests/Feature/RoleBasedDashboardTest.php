<?php

use App\Filament\Pages\ErpDashboard;
use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use Database\Seeders\FullPlatformDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

test('ErpDashboard personalizes hero, KPIs, workflows, and modules per user role', function (): void {
    $this->seed(FullPlatformDemoSeeder::class);

    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $invokeDashboard = static function (string $email): array {
        $user = User::query()->where('email', $email)->firstOrFail();
        test()->actingAs($user);
        $page = new ErpDashboard;
        $method = new ReflectionMethod($page, 'getViewData');

        return $method->invoke($page);
    };

    // 1. Cashier sees POS & Van Settlement, NOT HR, NOT Financial Statements, NOT Gate Logs
    $cashierData = $invokeDashboard('cashier.sha@hboccd.com');
    $cashierCardTitles = collect($cashierData['cards'])->pluck('title')->all();
    expect($cashierData['primaryRole'])->toBe('Cashier')
        ->and($cashierCardTitles)->toContain('Cashier Counter (POS)', 'Van Daily Settlement')
        ->and($cashierCardTitles)->not->toContain('HR & Payroll Dashboard', 'Financial Statements', 'Gate Logs (Incoming Trucks)');

    // 2. Security Officer sees Gate Logs & Goods Receipts, NOT Cashier POS, NOT Bank Statement, NOT HR
    $securityData = $invokeDashboard('security.sha@hboccd.com');
    $securityCardTitles = collect($securityData['cards'])->pluck('title')->all();
    expect($securityData['primaryRole'])->toBe('Security Officer')
        ->and($securityCardTitles)->toContain('Gate Logs (Incoming Trucks)', 'Goods Receipts (GRN)')
        ->and($securityCardTitles)->not->toContain('Bank Statement', 'HR & Payroll Dashboard', 'Financial Statements');

    // 3. HR Officer sees HR & Payroll Dashboard, NOT Cashier POS, NOT Warehouse Stock, NOT Bank Statement
    $hrData = $invokeDashboard('hr.sha@hboccd.com');
    $hrCardTitles = collect($hrData['cards'])->pluck('title')->all();
    expect($hrData['primaryRole'])->toBe('HR Officer')
        ->and($hrCardTitles)->toContain('HR & Payroll Dashboard')
        ->and($hrCardTitles)->not->toContain('Cashier Counter (POS)', 'Warehouse Stock (Loads)', 'Bank Statement');

    // 4. Finance/Accountant sees Supplier Invoices, Bank Statement, Financial Statements, NOT Gate Logs, NOT HR
    $financeData = $invokeDashboard('finance.sha@hboccd.com');
    $financeCardTitles = collect($financeData['cards'])->pluck('title')->all();
    expect($financeData['primaryRole'])->toBe('Finance/Accountant')
        ->and($financeCardTitles)->toContain('Supplier Invoices & Payments', 'Bank Statement', 'Financial Statements')
        ->and($financeCardTitles)->not->toContain('Gate Logs (Incoming Trucks)', 'HR & Payroll Dashboard');

    // 5. Owner/General Manager sees full executive suite
    $ownerData = $invokeDashboard('owner@hboccd.com');
    $ownerCardTitles = collect($ownerData['cards'])->pluck('title')->all();
    expect($ownerData['primaryRole'])->toBe('Owner/General Manager')
        ->and($ownerCardTitles)->toContain('Owner Dashboard & Reports', 'Cashier Counter (POS)', 'HR & Payroll Dashboard', 'Financial Statements')
        ->and(count($ownerCardTitles))->toBeGreaterThan(count($cashierCardTitles));
});
