<?php

namespace App\Modules\Migration\Imports;

use App\Modules\Migration\DTOs\ImportContext;
use App\Modules\Migration\Models\OpeningBalance;
use App\Support\Rounding;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class OpeningEmptiesBalancesImportDefinition extends OpeningBalanceImportDefinition
{
    public function type(): string
    {
        return 'opening.empties_balances';
    }

    public function label(): string
    {
        return 'Opening Balances — Empties (Customers & Bottler)';
    }

    protected function category(): string
    {
        return 'empties_balance';
    }

    protected function amountColumn(): string
    {
        return 'value_etb';
    }

    public function headers(): array
    {
        return ['cutover_date', 'party_type', 'party_code', 'returnable_code', 'condition', 'qty_cases', 'value_etb'];
    }

    public function sampleRow(): array
    {
        return [
            'cutover_date' => '2026-07-01',
            'party_type' => 'customer',
            'party_code' => 'CUST-SHA-001',
            'returnable_code' => 'CRATE-24',
            'condition' => 'good',
            'qty_cases' => 25,
            'value_etb' => '5000.00',
        ];
    }

    public function rules(): array
    {
        return [
            'cutover_date' => ['required', 'date'],
            'party_type' => ['required', 'in:customer,bottler'],
            'party_code' => ['required', 'string', 'max:60'],
            'returnable_code' => ['required', 'string', 'max:60'],
            'condition' => ['nullable', 'in:good,damaged,foreign,broken'],
            'qty_cases' => ['required', 'integer', 'min:1'],
            'value_etb' => ['required', 'numeric', 'min:0'],
        ];
    }

    public function naturalKey(array $row): string
    {
        return implode('|', [
            strtolower(trim((string) ($row['party_type'] ?? ''))),
            strtoupper(trim((string) ($row['party_code'] ?? ''))),
            strtoupper(trim((string) ($row['returnable_code'] ?? ''))),
            strtolower(trim((string) ($row['condition'] ?? 'good'))),
        ]);
    }

    public function rowToModel(array $row, ImportContext $context): Model
    {
        $branchId = (int) $context->branchId;
        $partyType = strtolower(trim((string) $row['party_type']));
        $partyCode = trim((string) $row['party_code']);

        $partyId = $partyType === 'customer'
            ? DB::table('customers')->where('branch_id', $branchId)->where('code', $partyCode)->value('id')
            : DB::table('suppliers')->where('code', $partyCode)->value('id');

        if (! is_numeric($partyId)) {
            throw new DomainException("{$partyType} [{$partyCode}] not found.");
        }

        $itemId = DB::table('returnable_items')->where('code', trim((string) $row['returnable_code']))->value('id');
        if (! is_numeric($itemId)) {
            throw new DomainException("Returnable item [{$row['returnable_code']}] not found.");
        }

        $valueEtb = (string) Rounding::money((string) $row['value_etb']);
        $qtyCases = (int) $row['qty_cases'];
        $condition = ($row['condition'] ?? '') !== '' ? (string) $row['condition'] : 'good';
        $cutoverDate = (string) $row['cutover_date'];

        return $this->postOnce(
            row: $row,
            context: $context,
            cutoverDate: $cutoverDate,
            amountEtb: $valueEtb,
            qty: $qtyCases,
            onCreate: static function (OpeningBalance $doc) use ($branchId, $partyType, $partyId, $itemId, $condition, $qtyCases, $valueEtb, $cutoverDate, $context): void {
                DB::table('empties_ledger')->insert([
                    'branch_id' => $branchId,
                    'party_type' => $partyType,
                    'party_id' => (int) $partyId,
                    'returnable_item_id' => (int) $itemId,
                    'condition' => $condition,
                    'qty_delta' => $qtyCases,
                    'value_delta' => $valueEtb,
                    'document_type' => OpeningBalance::class,
                    'document_id' => $doc->id,
                    'document_no' => $doc->document_no,
                    'user_id' => $context->userId,
                    'posted_at' => $cutoverDate.' 00:00:00',
                    'notes' => 'Go-live opening empties balance',
                    'created_at' => now(),
                ]);
            },
        );
    }
}
