<?php

namespace App\Modules\Catalog\Imports;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ReturnableDeposit;
use App\Modules\Catalog\Models\ReturnableItem;
use App\Modules\Catalog\Models\ReturnableLink;
use App\Modules\Migration\Contracts\ImportDefinition;
use App\Modules\Migration\DTOs\ImportContext;
use App\Modules\Migration\DTOs\ImportRowIssue;
use App\Support\Rounding;
use Illuminate\Database\Eloquent\Model;

class ReturnablesImportDefinition extends ImportDefinition
{
    public function type(): string
    {
        return 'catalog.returnables';
    }

    public function label(): string
    {
        return 'Returnable Items, Deposits & Links';
    }

    public function headers(): array
    {
        return [
            'returnable_code',
            'returnable_name',
            'returnable_type',
            'deposit_amount',
            'vat_treatment',
            'effective_from',
            'product_code',
            'qty_per_case',
            'empty_case_code',
        ];
    }

    public function sampleRow(): array
    {
        return [
            'returnable_code' => 'BTL-300',
            'returnable_name' => '300ml Returnable Glass Bottle',
            'returnable_type' => ReturnableItem::TYPE_BOTTLE,
            'deposit_amount' => '10.00',
            'vat_treatment' => ReturnableDeposit::VAT_NONE,
            'effective_from' => '2026-01-01',
            'product_code' => 'COKE-300-CR-24RB',
            'qty_per_case' => 24,
            'empty_case_code' => 'EMP-300-CR-24RB',
        ];
    }

    public function rules(): array
    {
        return [
            'returnable_code' => ['required', 'string', 'max:60'],
            'returnable_name' => ['required', 'string', 'max:160'],
            'returnable_type' => ['required', 'in:bottle,crate,pallet'],
            'deposit_amount' => ['nullable', 'numeric', 'min:0'],
            'vat_treatment' => ['nullable', 'in:inclusive,exclusive,none'],
            'effective_from' => ['nullable', 'date'],
            'product_code' => ['nullable', 'string', 'exists:products,code'],
            'qty_per_case' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function naturalKey(array $row): string
    {
        return strtoupper((string) ($row['returnable_code'] ?? '')).'|'.strtoupper((string) ($row['product_code'] ?? ''));
    }

    public function dataQualityChecks(array $row, ImportContext $context, array $allRows = []): array
    {
        $issues = [];
        $emptyCode = $row['empty_case_code'] ?? null;

        if ($emptyCode !== null && ! Product::query()->where('code', $emptyCode)->exists()) {
            $issues[] = new ImportRowIssue(
                column: 'empty_case_code',
                message: "Referenced empty-case SKU [{$emptyCode}] is missing from products.",
                severity: ImportRowIssue::SEVERITY_WARNING,
            );
        }

        return $issues;
    }

    public function rowToModel(array $row, ImportContext $context): Model
    {
        $item = ReturnableItem::query()->updateOrCreate(
            ['code' => (string) $row['returnable_code']],
            [
                'name' => (string) $row['returnable_name'],
                'type' => (string) $row['returnable_type'],
            ],
        );

        if (($row['deposit_amount'] ?? null) !== null && ($row['effective_from'] ?? null) !== null) {
            ReturnableDeposit::query()->updateOrCreate(
                [
                    'returnable_item_id' => $item->id,
                    'effective_from' => (string) $row['effective_from'],
                ],
                [
                    'deposit_amount' => (string) Rounding::money((string) $row['deposit_amount']),
                    'vat_treatment' => $row['vat_treatment'] ?? ReturnableDeposit::VAT_NONE,
                ],
            );
        }

        if (($row['product_code'] ?? null) !== null && ($row['qty_per_case'] ?? null) !== null) {
            $product = Product::query()->where('code', (string) $row['product_code'])->firstOrFail();
            $emptyProductId = ($row['empty_case_code'] ?? null) !== null
                ? Product::query()->where('code', (string) $row['empty_case_code'])->value('id')
                : null;

            ReturnableLink::query()->updateOrCreate(
                [
                    'product_id' => $product->id,
                    'returnable_item_id' => $item->id,
                ],
                [
                    'qty_per_case' => (int) $row['qty_per_case'],
                    'empty_case_product_id' => is_numeric($emptyProductId) ? (int) $emptyProductId : null,
                ],
            );
        }

        return $item;
    }
}
