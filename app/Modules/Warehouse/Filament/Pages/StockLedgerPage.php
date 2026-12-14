<?php

namespace App\Modules\Warehouse\Filament\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Warehouse\Contracts\StockQueryServiceContract;
use App\Modules\Warehouse\DTOs\StockStatus;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;

class StockLedgerPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $navigationGroup = 'Warehouse';

    protected static ?string $navigationLabel = 'Stock Ledger';

    protected static ?string $title = 'Stock Ledger Explorer';

    protected static ?string $slug = 'stock-ledger';

    protected static ?int $navigationSort = 60;

    protected static string $view = 'warehouse::stock-ledger';

    public string $statusFilter = '';

    public string $productCodeFilter = '';

    public string $documentNoFilter = '';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && app(AccessServiceContract::class)->can($user, 'warehouse.stock.view');
    }

    /**
     * @return list<string>
     */
    public function statuses(): array
    {
        return StockStatus::ALL;
    }

    /**
     * @return list<array{
     *     id: int,
     *     posted_at: string,
     *     document_no: string,
     *     document_type: string,
     *     product_code: string,
     *     batch_code: string,
     *     location_code: string,
     *     status: string,
     *     qty_delta_units: int,
     *     qty_display: string,
     *     reason: string,
     * }>
     */
    public function getEntries(): array
    {
        $branchId = app(BranchContextContract::class)->currentBranchId();
        $queries = app(StockQueryServiceContract::class);

        $query = DB::table('stock_ledger')
            ->join('products', 'products.id', '=', 'stock_ledger.product_id')
            ->join('batches', 'batches.id', '=', 'stock_ledger.batch_id')
            ->join('locations', 'locations.id', '=', 'stock_ledger.location_id')
            ->orderByDesc('stock_ledger.id')
            ->limit(100)
            ->select([
                'stock_ledger.id',
                'stock_ledger.posted_at',
                'stock_ledger.document_no',
                'stock_ledger.document_type',
                'products.code as product_code',
                'products.units_per_case',
                'batches.batch_code',
                'locations.code as location_code',
                'stock_ledger.status',
                'stock_ledger.qty_delta_units',
                'stock_ledger.reason',
            ]);

        if ($branchId !== null) {
            $query->where('stock_ledger.branch_id', $branchId);
        }

        if ($this->statusFilter !== '') {
            $query->where('stock_ledger.status', $this->statusFilter);
        }

        if ($this->productCodeFilter !== '') {
            $query->where('products.code', 'like', '%'.$this->productCodeFilter.'%');
        }

        if ($this->documentNoFilter !== '') {
            $query->where('stock_ledger.document_no', 'like', '%'.$this->documentNoFilter.'%');
        }

        $entries = [];
        foreach ($query->get() as $row) {
            $delta = (int) $row->qty_delta_units;
            $entries[] = [
                'id' => (int) $row->id,
                'posted_at' => (string) $row->posted_at,
                'document_no' => (string) $row->document_no,
                'document_type' => (string) $row->document_type,
                'product_code' => (string) $row->product_code,
                'batch_code' => (string) $row->batch_code,
                'location_code' => (string) $row->location_code,
                'status' => (string) $row->status,
                'qty_delta_units' => $delta,
                'qty_display' => $queries->formatQty($delta, (int) $row->units_per_case),
                'reason' => (string) ($row->reason ?? ''),
            ];
        }

        return $entries;
    }
}
