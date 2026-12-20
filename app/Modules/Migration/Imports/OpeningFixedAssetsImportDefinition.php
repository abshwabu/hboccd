<?php

namespace App\Modules\Migration\Imports;

use App\Modules\Migration\DTOs\ImportContext;
use App\Modules\Migration\Models\OpeningBalance;
use App\Support\Rounding;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class OpeningFixedAssetsImportDefinition extends OpeningBalanceImportDefinition
{
    public function type(): string
    {
        return 'opening.fixed_assets';
    }

    public function label(): string
    {
        return 'Opening Balances — Fixed Assets';
    }

    protected function category(): string
    {
        return 'fixed_asset';
    }

    protected function amountColumn(): string
    {
        return 'cost';
    }

    public function headers(): array
    {
        return ['cutover_date', 'asset_code', 'name', 'category', 'acquisition_date', 'cost', 'salvage_value', 'useful_life_months', 'accumulated_depreciation'];
    }

    public function sampleRow(): array
    {
        return [
            'cutover_date' => '2026-07-01',
            'asset_code' => 'FA-SHA-001',
            'name' => 'Isuzu NPR Delivery Van',
            'category' => 'vehicles',
            'acquisition_date' => '2024-01-01',
            'cost' => '2500000.00',
            'salvage_value' => '250000.00',
            'useful_life_months' => 60,
            'accumulated_depreciation' => '750000.00',
        ];
    }

    public function rules(): array
    {
        return [
            'cutover_date' => ['required', 'date'],
            'asset_code' => ['required', 'string', 'max:64'],
            'name' => ['required', 'string', 'max:160'],
            'category' => ['required', 'string', 'max:64'],
            'acquisition_date' => ['required', 'date'],
            'cost' => ['required', 'numeric', 'gt:0'],
            'salvage_value' => ['nullable', 'numeric', 'min:0'],
            'useful_life_months' => ['required', 'integer', 'min:1'],
            'accumulated_depreciation' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    public function naturalKey(array $row): string
    {
        return strtoupper(trim((string) ($row['asset_code'] ?? '')));
    }

    public function rowToModel(array $row, ImportContext $context): Model
    {
        $branchId = (int) $context->branchId;
        $cost = (string) Rounding::money((string) $row['cost']);
        $salvage = (string) Rounding::money((string) ($row['salvage_value'] ?? '0.00'));
        $accum = (string) Rounding::money((string) ($row['accumulated_depreciation'] ?? '0.00'));
        $cutoverDate = (string) $row['cutover_date'];

        return $this->postOnce(
            row: $row,
            context: $context,
            cutoverDate: $cutoverDate,
            amountEtb: $cost,
            qty: 1,
            onCreate: static function (OpeningBalance $doc) use ($branchId, $row, $cost, $salvage, $accum): void {
                DB::table('fixed_assets')->insert([
                    'branch_id' => $branchId,
                    'asset_code' => strtoupper(trim((string) $row['asset_code'])),
                    'name' => trim((string) $row['name']),
                    'category' => trim((string) $row['category']),
                    'acquisition_date' => (string) $row['acquisition_date'],
                    'cost' => $cost,
                    'salvage_value' => $salvage,
                    'useful_life_months' => (int) $row['useful_life_months'],
                    'accumulated_depreciation' => $accum,
                    'status' => 'active',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            },
        );
    }
}
