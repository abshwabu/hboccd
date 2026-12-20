<?php

namespace App\Modules\Finance\Imports;

use App\Modules\Finance\Models\Account;
use App\Modules\Migration\Contracts\ImportDefinition;
use App\Modules\Migration\DTOs\ImportContext;
use Illuminate\Database\Eloquent\Model;

class ChartOfAccountsImportDefinition extends ImportDefinition
{
    public function type(): string
    {
        return 'finance.accounts';
    }

    public function label(): string
    {
        return 'Chart of Accounts';
    }

    public function headers(): array
    {
        return [
            'code',
            'name',
            'type',
            'parent_code',
            'is_postable',
            'is_active',
        ];
    }

    public function sampleRow(): array
    {
        return [
            'code' => '1010',
            'name' => 'Cash on Hand',
            'type' => 'asset',
            'parent_code' => '',
            'is_postable' => '1',
            'is_active' => '1',
        ];
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:160'],
            'type' => ['required', 'in:asset,liability,equity,income,revenue,expense'],
            'parent_code' => ['nullable', 'string', 'max:32'],
            'is_postable' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function naturalKey(array $row): string
    {
        return strtoupper(trim((string) ($row['code'] ?? '')));
    }

    public function rowToModel(array $row, ImportContext $context): Model
    {
        $parentId = null;
        if (($row['parent_code'] ?? '') !== '') {
            $rawParent = Account::query()->where('code', trim((string) $row['parent_code']))->value('id');
            $parentId = is_numeric($rawParent) ? (int) $rawParent : null;
        }

        return Account::query()->updateOrCreate(
            ['code' => trim((string) $row['code'])],
            [
                'name' => trim((string) $row['name']),
                'type' => (string) $row['type'],
                'parent_id' => $parentId,
                'is_postable' => ($row['is_postable'] ?? '1') !== '0',
                'is_active' => ($row['is_active'] ?? '1') !== '0',
            ],
        );
    }

    public function reconcile(array $sourceRows, ImportContext $context): array
    {
        $codes = array_values(array_unique(array_map(
            static fn (array $r): string => trim((string) ($r['code'] ?? '')),
            $sourceRows,
        )));

        $imported = $codes === [] ? 0 : Account::query()->whereIn('code', $codes)->count();

        return [
            'rows_in_file' => count($sourceRows),
            'rows_imported' => $imported,
            'file_total' => (string) count($codes),
            'system_total' => (string) $imported,
        ];
    }
}
