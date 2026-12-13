<?php

namespace App\Modules\Parties\Imports;

use App\Modules\Migration\Contracts\ImportDefinition;
use App\Modules\Migration\DTOs\ImportContext;
use App\Modules\Parties\Models\Bank;
use App\Modules\Parties\Models\BankAccount;
use Illuminate\Database\Eloquent\Model;

class BanksAndAccountsImportDefinition extends ImportDefinition
{
    public function type(): string
    {
        return 'parties.banks_accounts';
    }

    public function label(): string
    {
        return 'Banks & Branch Accounts';
    }

    public function isBranchScoped(): bool
    {
        return true;
    }

    public function headers(): array
    {
        return ['bank_code', 'bank_name', 'account_name', 'account_no', 'account_type'];
    }

    public function sampleRow(): array
    {
        return [
            'bank_code' => 'CBO',
            'bank_name' => 'Commercial Bank of Oromia',
            'account_name' => 'Shashemene Collection',
            'account_no' => '1000123456789',
            'account_type' => BankAccount::TYPE_COLLECTION,
        ];
    }

    public function rules(): array
    {
        return [
            'bank_code' => ['required', 'string', 'max:40'],
            'bank_name' => ['required', 'string', 'max:160'],
            'account_type' => ['nullable', 'in:company,collection'],
        ];
    }

    public function naturalKey(array $row): string
    {
        return strtoupper((string) ($row['bank_code'] ?? '')).'|'.($row['account_no'] ?? '');
    }

    public function rowToModel(array $row, ImportContext $context): Model
    {
        $bank = Bank::query()->updateOrCreate(
            ['code' => (string) $row['bank_code']],
            [
                'name' => (string) $row['bank_name'],
                'is_active' => true,
            ],
        );

        if (($row['account_no'] ?? null) !== null && ($row['account_name'] ?? null) !== null) {
            return BankAccount::query()->updateOrCreate(
                [
                    'branch_id' => $context->branchId,
                    'bank_id' => $bank->id,
                    'account_no' => (string) $row['account_no'],
                ],
                [
                    'account_name' => (string) $row['account_name'],
                    'type' => $row['account_type'] ?? BankAccount::TYPE_COLLECTION,
                    'is_active' => true,
                ],
            );
        }

        return $bank;
    }
}
