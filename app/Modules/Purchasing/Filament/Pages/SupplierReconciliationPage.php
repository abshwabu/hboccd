<?php

namespace App\Modules\Purchasing\Filament\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Purchasing\Contracts\SupplierPaymentServiceContract;
use App\Modules\Purchasing\Filament\Resources\PurchaseOrderResource;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;

class SupplierReconciliationPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-scale';

    protected static ?string $navigationGroup = 'Purchasing';

    protected static ?string $navigationLabel = 'Supplier Reconciliation';

    protected static ?string $title = 'Monthly Supplier Reconciliation';

    protected static ?string $slug = 'supplier-reconciliation';

    protected static ?int $navigationSort = 50;

    protected static string $view = 'purchasing::supplier-reconciliation';

    public int $supplierId = 0;

    public string $yearMonth = '';

    public string $statementOpening = '0.00';

    public string $statementInvoices = '0.00';

    public string $statementCredits = '0.00';

    public string $statementPayments = '0.00';

    public string $statementClosing = '0.00';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && app(AccessServiceContract::class)->can($user, 'purchasing.bottler_invoices.view');
    }

    public function mount(): void
    {
        $this->yearMonth = CarbonImmutable::now('Africa/Addis_Ababa')->format('Y-m');
        $suppliers = PurchaseOrderResource::supplierOptions();
        $first = array_key_first($suppliers);
        if (is_int($first)) {
            $this->supplierId = $first;
        }
    }

    /**
     * @return array<int, string>
     */
    public function supplierOptions(): array
    {
        return PurchaseOrderResource::supplierOptions();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getReconciliation(): ?array
    {
        $branchId = app(BranchContextContract::class)->currentBranchId();
        if ($branchId === null || $this->supplierId <= 0 || $this->yearMonth === '') {
            return null;
        }

        return app(SupplierPaymentServiceContract::class)->reconcileMonth(
            branchId: $branchId,
            supplierId: $this->supplierId,
            yearMonth: $this->yearMonth,
            statementOpening: $this->statementOpening !== '' ? $this->statementOpening : '0.00',
            statementInvoices: $this->statementInvoices !== '' ? $this->statementInvoices : '0.00',
            statementCredits: $this->statementCredits !== '' ? $this->statementCredits : '0.00',
            statementPayments: $this->statementPayments !== '' ? $this->statementPayments : '0.00',
            statementClosing: $this->statementClosing !== '' ? $this->statementClosing : '0.00',
        );
    }
}
