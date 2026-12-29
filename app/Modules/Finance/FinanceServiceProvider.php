<?php

namespace App\Modules\Finance;

use App\Modules\Finance\Contracts\AutoPostingServiceContract;
use App\Modules\Finance\Contracts\FinancialReportingServiceContract;
use App\Modules\Finance\Contracts\InventoryCostServiceContract;
use App\Modules\Finance\Contracts\JournalServiceContract;
use App\Modules\Finance\Contracts\LedgerAndBankingServiceContract;
use App\Modules\Finance\Imports\ChartOfAccountsImportDefinition;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Models\AccountMapping;
use App\Modules\Finance\Models\BankStatementLine;
use App\Modules\Finance\Models\CostCentre;
use App\Modules\Finance\Models\FiscalPeriod;
use App\Modules\Finance\Models\FiscalYear;
use App\Modules\Finance\Models\FixedAsset;
use App\Modules\Finance\Models\InventoryCost;
use App\Modules\Finance\Models\Journal;
use App\Modules\Finance\Models\JournalLine;
use App\Modules\Finance\Models\MonthEndClose;
use App\Modules\Finance\Models\OperatingExpense;
use App\Modules\Finance\Policies\FinancePolicy;
use App\Modules\Finance\Services\AutoPostingService;
use App\Modules\Finance\Services\FinancialReportingService;
use App\Modules\Finance\Services\InventoryCostService;
use App\Modules\Finance\Services\JournalService;
use App\Modules\Finance\Services\LedgerAndBankingService;
use App\Modules\Finance\Services\OperationalAutoPostingSyncService;
use App\Modules\Hr\Events\PayrollPosted;
use App\Modules\Migration\Contracts\ImportRegistryContract;
use App\Modules\Purchasing\Events\SupplierInvoiceRegistered;
use App\Modules\Purchasing\Events\SupplierPaymentPaid;
use App\Modules\Sales\Events\SalesInvoicePosted;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class FinanceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(JournalService::class);
        $this->app->alias(JournalService::class, JournalServiceContract::class);

        $this->app->singleton(InventoryCostService::class);
        $this->app->alias(InventoryCostService::class, InventoryCostServiceContract::class);

        $this->app->singleton(AutoPostingService::class);
        $this->app->alias(AutoPostingService::class, AutoPostingServiceContract::class);

        $this->app->singleton(LedgerAndBankingService::class);
        $this->app->alias(LedgerAndBankingService::class, LedgerAndBankingServiceContract::class);

        $this->app->singleton(FinancialReportingService::class);
        $this->app->alias(FinancialReportingService::class, FinancialReportingServiceContract::class);

        $this->app->singleton(OperationalAutoPostingSyncService::class);
    }

    public function boot(): void
    {
        Gate::policy(Account::class, FinancePolicy::class);
        Gate::policy(AccountMapping::class, FinancePolicy::class);
        Gate::policy(BankStatementLine::class, FinancePolicy::class);
        Gate::policy(CostCentre::class, FinancePolicy::class);
        Gate::policy(FiscalYear::class, FinancePolicy::class);
        Gate::policy(FiscalPeriod::class, FinancePolicy::class);
        Gate::policy(FixedAsset::class, FinancePolicy::class);
        Gate::policy(InventoryCost::class, FinancePolicy::class);
        Gate::policy(Journal::class, FinancePolicy::class);
        Gate::policy(JournalLine::class, FinancePolicy::class);
        Gate::policy(MonthEndClose::class, FinancePolicy::class);
        Gate::policy(OperatingExpense::class, FinancePolicy::class);

        if ($this->app->bound(ImportRegistryContract::class)) {
            $this->app->make(ImportRegistryContract::class)->register(new ChartOfAccountsImportDefinition);
        }

        Event::listen(SalesInvoicePosted::class, function (SalesInvoicePosted $event): void {
            $this->app->make(OperationalAutoPostingSyncService::class)->syncSalesInvoice($event->invoiceId);
        });

        Event::listen(SupplierInvoiceRegistered::class, function (SupplierInvoiceRegistered $event): void {
            $this->app->make(OperationalAutoPostingSyncService::class)->syncSupplierInvoice($event->subjectId);
        });

        Event::listen(SupplierPaymentPaid::class, function (SupplierPaymentPaid $event): void {
            $this->app->make(OperationalAutoPostingSyncService::class)->syncSupplierPayment($event->subjectId);
        });

        Event::listen(PayrollPosted::class, function (PayrollPosted $event): void {
            $this->app->make(OperationalAutoPostingSyncService::class)->syncPayrollRun($event->payrollRunId);
        });
    }
}
