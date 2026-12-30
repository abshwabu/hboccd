<?php

namespace App\Providers\Filament;

use App\Filament\Pages\ErpDashboard;
use App\Modules\Core\Filament\Pages\Auth\EditProfile;
use App\Modules\Core\Filament\Pages\Auth\Login;
use App\Modules\Core\Http\Middleware\ApplyBranchAndSessionPolicy;
use App\Modules\Credit\Filament\Pages\AccountReviewPage;
use App\Modules\Credit\Filament\Pages\AgingAndStatementsPage;
use App\Modules\Credit\Filament\Pages\CollectionsAndChequesPage;
use App\Modules\Credit\Filament\Pages\CustomerReturnsPage;
use App\Modules\Credit\Filament\Pages\PromotionsManagerPage;
use App\Modules\Finance\Filament\Pages\AccountMappingsPage;
use App\Modules\Finance\Filament\Pages\BalanceSheetPage;
use App\Modules\Finance\Filament\Pages\BankStatementPage;
use App\Modules\Finance\Filament\Pages\FinancialStatementsPage;
use App\Modules\Finance\Filament\Pages\IncomeStatementPage;
use App\Modules\Finance\Filament\Pages\OperatingExpensesPage;
use App\Modules\Finance\Filament\Pages\TrialBalancePage;
use App\Modules\Fleet\Filament\Pages\FleetCostDashboardPage;
use App\Modules\Fleet\Filament\Pages\FleetOperationsPage;
use App\Modules\Hr\Filament\Pages\HrCompliancePage;
use App\Modules\Hr\Filament\Pages\HrDashboardPage;
use App\Modules\Hr\Filament\Pages\LeaveAndAttendancePage;
use App\Modules\Hr\Filament\Pages\PayrollPage;
use App\Modules\Reporting\Filament\Pages\OwnerDashboardPage;
use App\Modules\Reporting\Filament\Pages\ReportViewerPage;
use App\Modules\Van\Filament\Pages\VanSettlementPage;
use App\Modules\Warehouse\Filament\Pages\WarehouseProductsPage;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\MenuItem;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Filament\Widgets;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    /**
     * Ordered back-office navigation groups shared across all modules.
     *
     * @var list<string>
     */
    public const array NAVIGATION_GROUPS = [
        'Operations',
        'Purchasing',
        'Warehouse',
        'Empties',
        'Sales',
        'Van',
        'Credit',
        'Finance',
        'HR',
        'Fleet',
        'Reports',
        'Administration',
    ];

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login(Login::class)
            ->profile(EditProfile::class, isSimple: false)
            ->userMenuItems([
                'change_password' => MenuItem::make()
                    ->label('Change Password')
                    ->icon('heroicon-o-key')
                    ->url(static fn (): string => EditProfile::getUrl()),
            ])
            ->brandName('Haji Buno OCCD ERP')
            ->brandLogo(static fn (): View => view('filament.brand-logo'))
            ->brandLogoHeight('2.25rem')
            ->colors([
                'primary' => Color::Red,
                'gray' => Color::Slate,
            ])
            ->globalSearch(false)
            ->databaseNotifications()
            ->databaseNotificationsPolling('4s')
            ->sidebarCollapsibleOnDesktop()
            ->navigationGroups(array_map(
                static fn (string $label): NavigationGroup => NavigationGroup::make($label),
                self::NAVIGATION_GROUPS,
            ))
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                static fn (): View => view('filament.partials.dashboard-styles'),
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                static fn (): View => view('filament.partials.reverb-echo'),
            )
            ->renderHook(
                PanelsRenderHook::USER_MENU_BEFORE,
                static fn (): View => view('filament.topbar-branch-switcher-slot'),
            )
            ->pages([
                ErpDashboard::class,
                VanSettlementPage::class,
                AccountReviewPage::class,
                CollectionsAndChequesPage::class,
                AgingAndStatementsPage::class,
                CustomerReturnsPage::class,
                PromotionsManagerPage::class,
                AccountMappingsPage::class,
                BankStatementPage::class,
                FinancialStatementsPage::class,
                TrialBalancePage::class,
                IncomeStatementPage::class,
                BalanceSheetPage::class,
                OperatingExpensesPage::class,
                HrDashboardPage::class,
                PayrollPage::class,
                LeaveAndAttendancePage::class,
                HrCompliancePage::class,
                FleetOperationsPage::class,
                FleetCostDashboardPage::class,
                OwnerDashboardPage::class,
                ReportViewerPage::class,
                WarehouseProductsPage::class,
            ])
            ->widgets([
                Widgets\AccountWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                ApplyBranchAndSessionPolicy::class,
            ]);
    }
}
