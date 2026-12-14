<?php

namespace App\Modules\Warehouse\Imports;

use App\Modules\Migration\Contracts\ImportDefinition;
use App\Modules\Migration\DTOs\ImportContext;
use App\Modules\Warehouse\Contracts\StockServiceContract;
use App\Modules\Warehouse\DTOs\StockDocumentRef;
use App\Modules\Warehouse\DTOs\StockStatus;
use App\Modules\Warehouse\Models\Batch;
use App\Modules\Warehouse\Models\Location;
use App\Modules\Warehouse\Models\StockLedgerEntry;
use App\Support\Qty;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Opening stock importer registered in Module 04 and intended for go-live cutover in Module 18.
 * Writes through StockServiceContract so every opening balance has a matching append-only stock_ledger row.
 */
class OpeningStockImportDefinition extends ImportDefinition
{
    public function __construct(private readonly StockServiceContract $stock) {}

    public function type(): string
    {
        return 'warehouse.opening_stock';
    }

    public function label(): string
    {
        return 'Opening Stock (Module 18 Cutover)';
    }

    public function isBranchScoped(): bool
    {
        return true;
    }

    public function headers(): array
    {
        return [
            'product_code',
            'batch_code',
            'production_date',
            'expiry_date',
            'location_code',
            'status',
            'qty_cases',
            'qty_loose',
            'reason',
        ];
    }

    public function sampleRow(): array
    {
        return [
            'product_code' => 'COKE-300-CR-24RB',
            'batch_code' => 'OPEN-2026-01',
            'production_date' => '2026-05-01',
            'expiry_date' => '2027-05-01',
            'location_code' => 'A-01-1',
            'status' => StockStatus::AVAILABLE,
            'qty_cases' => 100,
            'qty_loose' => 0,
            'reason' => 'Go-live opening stock',
        ];
    }

    public function rules(): array
    {
        return [
            'product_code' => ['required', 'string', 'exists:products,code'],
            'batch_code' => ['required', 'string', 'max:80'],
            'production_date' => ['nullable', 'date'],
            'expiry_date' => ['required', 'date'],
            'location_code' => ['required', 'string', 'max:60'],
            'status' => ['nullable', 'in:available,reserved,in_transit,quarantine,written_off'],
            'qty_cases' => ['required', 'integer', 'min:0'],
            'qty_loose' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function naturalKey(array $row): string
    {
        return implode('|', [
            strtoupper((string) ($row['product_code'] ?? '')),
            strtoupper((string) ($row['batch_code'] ?? '')),
            strtoupper((string) ($row['location_code'] ?? '')),
            strtolower((string) ($row['status'] ?? StockStatus::AVAILABLE)),
        ]);
    }

    public function rowToModel(array $row, ImportContext $context): Model
    {
        /** @var object{id: int, units_per_case: int}|null $product */
        $product = DB::table('products')
            ->where('code', (string) $row['product_code'])
            ->first(['id', 'units_per_case']);

        if ($product === null) {
            throw new DomainException("Product [{$row['product_code']}] not found.");
        }

        /** @var Location|null $location */
        $location = Location::withoutGlobalScopes()
            ->where('branch_id', $context->branchId)
            ->where('code', (string) $row['location_code'])
            ->first();

        if ($location === null) {
            throw new DomainException("Location [{$row['location_code']}] not found in branch #{$context->branchId}.");
        }

        $batch = Batch::query()->updateOrCreate(
            [
                'product_id' => (int) $product->id,
                'batch_code' => (string) $row['batch_code'],
            ],
            [
                'production_date' => $row['production_date'] ?? null,
                'expiry_date' => (string) $row['expiry_date'],
            ],
        );

        $status = $row['status'] ?? StockStatus::AVAILABLE;
        $qty = Qty::fromCases((int) $row['qty_cases'], (int) $product->units_per_case, (int) ($row['qty_loose'] ?? 0));
        $docNo = 'OPN-'.substr(sha1($this->naturalKey($row).'|'.$context->branchId), 0, 12);

        /** @var StockLedgerEntry|null $existing */
        $existing = StockLedgerEntry::withoutGlobalScopes()
            ->where('branch_id', $context->branchId)
            ->where('document_type', 'opening_stock_import')
            ->where('document_no', $docNo)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        return $this->stock->receive(
            productId: (int) $product->id,
            batchId: $batch->id,
            locationId: $location->id,
            qty: $qty,
            status: $status,
            document: new StockDocumentRef(
                documentType: 'opening_stock_import',
                documentId: $context->runId,
                documentNo: $docNo,
                userId: $context->userId,
                reason: $row['reason'] ?? 'Opening stock import',
            ),
        );
    }
}
