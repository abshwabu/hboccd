<?php

namespace App\Modules\Migration\Contracts;

use App\Modules\Migration\DTOs\ImportContext;
use App\Modules\Migration\DTOs\ImportRowIssue;
use Illuminate\Database\Eloquent\Model;

abstract class ImportDefinition
{
    abstract public function type(): string;

    abstract public function label(): string;

    /**
     * @return list<string>
     */
    abstract public function headers(): array;

    /**
     * @return array<string, scalar|null>
     */
    abstract public function sampleRow(): array;

    /**
     * Laravel validation rules keyed by normalized column name.
     *
     * @return array<string, mixed>
     */
    abstract public function rules(): array;

    /**
     * Natural key used to identify duplicate rows and make upserts idempotent.
     *
     * @param  array<string, string|null>  $row
     */
    abstract public function naturalKey(array $row): string;

    /**
     * Map a validated row into a persisted model (idempotent upsert).
     *
     * @param  array<string, string|null>  $row
     */
    abstract public function rowToModel(array $row, ImportContext $context): Model;

    /**
     * Domain-specific data quality checks (may return warnings or blocking errors).
     *
     * @param  array<string, string|null>  $row
     * @param  list<array<string, string|null>>  $allRows
     * @return list<ImportRowIssue>
     */
    public function dataQualityChecks(array $row, ImportContext $context, array $allRows = []): array
    {
        return [];
    }

    /**
     * Optional reconciliation returning source totals vs imported totals.
     *
     * @param  list<array<string, string|null>>  $sourceRows
     * @return array<string, mixed>
     */
    public function reconcile(array $sourceRows, ImportContext $context): array
    {
        return [
            'source_count' => count($sourceRows),
        ];
    }

    public function isBranchScoped(): bool
    {
        return false;
    }

    public function chunkSize(): int
    {
        return 100;
    }
}
