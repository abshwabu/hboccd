<?php

namespace App\Modules\Migration\Imports;

use App\Modules\Core\Contracts\DocumentNumberContract;
use App\Modules\Migration\Contracts\ImportDefinition;
use App\Modules\Migration\DTOs\ImportContext;
use App\Modules\Migration\Models\OpeningBalance;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Closure;
use Illuminate\Database\Eloquent\Model;

abstract class OpeningBalanceImportDefinition extends ImportDefinition
{
    abstract protected function category(): string;

    abstract protected function amountColumn(): string;

    public function isBranchScoped(): bool
    {
        return true;
    }

    /**
     * Post an immutable OpeningBalance document once per (branch_id, category, natural_key).
     * If already posted on an earlier run, returns the existing document idempotently without running $onCreate.
     *
     * @param  array<string, string|null>  $row
     * @param  Closure(OpeningBalance): void  $onCreate
     */
    protected function postOnce(
        array $row,
        ImportContext $context,
        string $cutoverDate,
        string $amountEtb,
        int $qty,
        Closure $onCreate,
    ): Model {
        $branchId = (int) $context->branchId;
        $natKey = $this->naturalKey($row);

        /** @var OpeningBalance|null $existing */
        $existing = OpeningBalance::withoutGlobalScopes()
            ->where('branch_id', $branchId)
            ->where('category', $this->category())
            ->where('natural_key', $natKey)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $docNo = app(DocumentNumberContract::class)->next('opening_balance', $branchId);

        /** @var OpeningBalance $doc */
        $doc = OpeningBalance::withoutGlobalScopes()->create([
            'branch_id' => $branchId,
            'document_no' => $docNo,
            'category' => $this->category(),
            'cutover_date' => $cutoverDate,
            'natural_key' => $natKey,
            'amount_etb' => (string) Rounding::money($amountEtb),
            'qty' => $qty,
            'status' => OpeningBalance::STATUS_POSTED,
            'payload' => $row,
            'posted_by' => $context->userId,
            'posted_at' => now(),
        ]);

        $onCreate($doc);

        return $doc;
    }

    public function reconcile(array $sourceRows, ImportContext $context): array
    {
        $col = $this->amountColumn();
        $fileTotal = BigDecimal::of('0.00');
        $keys = [];

        foreach ($sourceRows as $row) {
            $k = $this->naturalKey($row);
            $keys[$k] = Rounding::money((string) ($row[$col] ?? '0.00'));
        }

        foreach ($keys as $amt) {
            $fileTotal = $fileTotal->plus($amt);
        }

        $imported = $keys === []
            ? collect()
            : OpeningBalance::withoutGlobalScopes()
                ->where('branch_id', $context->branchId)
                ->where('category', $this->category())
                ->whereIn('natural_key', array_keys($keys))
                ->get();

        $systemTotal = BigDecimal::of('0.00');
        foreach ($imported as $doc) {
            $systemTotal = $systemTotal->plus(Rounding::money($doc->amount_etb));
        }

        return [
            'rows_in_file' => count($sourceRows),
            'rows_imported' => $imported->count(),
            'file_total' => (string) Rounding::money($fileTotal),
            'system_total' => (string) Rounding::money($systemTotal),
        ];
    }
}
