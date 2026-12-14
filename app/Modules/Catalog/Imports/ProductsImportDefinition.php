<?php

namespace App\Modules\Catalog\Imports;

use App\Modules\Catalog\Models\ExciseClass;
use App\Modules\Catalog\Models\ExciseClassRate;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductCategory;
use App\Modules\Core\Contracts\SettingsContract;
use App\Modules\Migration\Contracts\ImportDefinition;
use App\Modules\Migration\DTOs\ImportContext;
use App\Modules\Migration\DTOs\ImportRowIssue;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

class ProductsImportDefinition extends ImportDefinition
{
    public function __construct(private readonly SettingsContract $settings) {}

    public function type(): string
    {
        return 'catalog.products';
    }

    public function label(): string
    {
        return 'Products (SKUs)';
    }

    public function headers(): array
    {
        return [
            'code',
            'name',
            'brand',
            'category',
            'category_type',
            'pack_size',
            'units_per_case',
            'uom',
            'weight_kg',
            'is_returnable',
            'excise_class',
            'shelf_life_days',
            'min_remaining_shelf_life_days',
            'status',
            'barcode',
            'bottler_unit_price',
            'service_charge_per_case',
            'master_price',
            'empty_case_code',
        ];
    }

    public function sampleRow(): array
    {
        return [
            'code' => 'COKE-300-CR-24RB',
            'name' => 'Coca-Cola 300ml CR 24RB',
            'brand' => 'Coca-Cola',
            'category' => 'Full Goods',
            'category_type' => ProductCategory::TYPE_FULL_GOODS,
            'pack_size' => '300ml',
            'units_per_case' => 24,
            'uom' => 'case',
            'weight_kg' => '14.500',
            'is_returnable' => '1',
            'excise_class' => ExciseClass::CODE_SOFT_DRINK,
            'shelf_life_days' => 270,
            'min_remaining_shelf_life_days' => 30,
            'status' => 'active',
            'barcode' => '',
            'bottler_unit_price' => '434.4348',
            'service_charge_per_case' => '70.00',
            'master_price' => '613.04',
            'empty_case_code' => 'EMP-300-CR-24RB',
        ];
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:60'],
            'name' => ['required', 'string', 'max:200'],
            'brand' => ['required', 'string', 'max:100'],
            'category' => ['required', 'string', 'max:120'],
            'units_per_case' => ['required', 'integer', 'min:1'],
            'uom' => ['required', 'in:case,pack'],
            'excise_class' => ['required', 'in:SOFT_DRINK,CARBONATED_WATER,NONE'],
            'shelf_life_days' => ['nullable', 'integer', 'min:0'],
            'min_remaining_shelf_life_days' => ['nullable', 'integer', 'min:0'],
            'status' => ['nullable', 'in:active,inactive'],
            'weight_kg' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    public function naturalKey(array $row): string
    {
        return strtoupper((string) ($row['code'] ?? ''));
    }

    public function dataQualityChecks(array $row, ImportContext $context, array $allRows = []): array
    {
        $issues = [];

        if (($row['status'] ?? null) === null) {
            $issues[] = new ImportRowIssue(
                column: 'status',
                message: "SKU [{$row['code']}] has blank status; defaulted to active on import.",
                severity: ImportRowIssue::SEVERITY_WARNING,
            );
        }

        if (($row['weight_kg'] ?? null) === null) {
            $issues[] = new ImportRowIssue(
                column: 'weight_kg',
                message: "SKU [{$row['code']}] has blank weight_kg.",
                severity: ImportRowIssue::SEVERITY_WARNING,
            );
        }

        // Check master_price against computed landed cost ex-VAT (and shelf incl. VAT)
        if (($row['master_price'] ?? null) !== null
            && ($row['bottler_unit_price'] ?? null) !== null
            && ($row['service_charge_per_case'] ?? null) !== null
        ) {
            $tolerance = $this->resolvePriceTolerance();
            $exciseCode = strtoupper((string) ($row['excise_class'] ?? ExciseClass::CODE_NONE));
            $exciseRate = $this->resolveExciseRate($exciseCode);

            $bottler = Rounding::unitPrice((string) $row['bottler_unit_price']);
            $excise = Rounding::money($bottler->multipliedBy($exciseRate)->dividedBy(100, 10, RoundingMode::HalfUp));
            $service = Rounding::money((string) $row['service_charge_per_case']);
            $computedExVat = Rounding::money(Rounding::money($bottler)->plus($excise)->plus($service));
            $vat = Rounding::money($computedExVat->multipliedBy($this->resolveVatRate())->dividedBy(100, 10, RoundingMode::HalfUp));
            $computedInclVat = Rounding::money($computedExVat->plus($vat));

            $masterPrice = Rounding::money((string) $row['master_price']);
            $diffExVat = $masterPrice->minus($computedExVat)->abs();
            $diffInclVat = $masterPrice->minus($computedInclVat)->abs();

            if ($diffExVat->isGreaterThan($tolerance) && $diffInclVat->isGreaterThan($tolerance)) {
                $issues[] = new ImportRowIssue(
                    column: 'master_price',
                    message: "SKU [{$row['code']}] master price {$masterPrice} differs from computed landed cost {$computedExVat} (shelf incl. VAT {$computedInclVat}) beyond tolerance {$tolerance}.",
                    severity: ImportRowIssue::SEVERITY_WARNING,
                );
            }
        }

        // Flag referenced empty_case_code that is missing in DB and in this batch
        $emptyCode = $row['empty_case_code'] ?? null;
        if ($emptyCode !== null) {
            $batchCodes = array_map(
                static fn (array $r): string => strtoupper((string) ($r['code'] ?? '')),
                $allRows,
            );

            $existsInBatch = in_array(strtoupper($emptyCode), $batchCodes, true);
            $existsInDb = Product::query()->where('code', $emptyCode)->exists();

            if (! $existsInBatch && ! $existsInDb) {
                $issues[] = new ImportRowIssue(
                    column: 'empty_case_code',
                    message: "Referenced empty-case SKU [{$emptyCode}] is missing from products and the import file.",
                    severity: ImportRowIssue::SEVERITY_WARNING,
                );
            }
        }

        return $issues;
    }

    public function rowToModel(array $row, ImportContext $context): Model
    {
        $categoryType = $row['category_type'] ?? ProductCategory::TYPE_FULL_GOODS;
        $category = ProductCategory::query()->firstOrCreate(
            ['name' => (string) $row['category']],
            ['type' => $categoryType],
        );

        $exciseCode = strtoupper((string) $row['excise_class']);
        $exciseClass = ExciseClass::query()->where('code', $exciseCode)->firstOrFail();

        $isReturnable = in_array(strtolower((string) ($row['is_returnable'] ?? '0')), ['1', 'true', 'yes', 'y'], true);

        return Product::query()->updateOrCreate(
            ['code' => (string) $row['code']],
            [
                'name' => (string) $row['name'],
                'brand' => (string) $row['brand'],
                'category_id' => $category->id,
                'pack_size' => $row['pack_size'] ?? null,
                'units_per_case' => (int) $row['units_per_case'],
                'uom' => (string) $row['uom'],
                'weight_kg' => $row['weight_kg'] ?? null,
                'is_returnable' => $isReturnable,
                'excise_class_id' => $exciseClass->id,
                'shelf_life_days' => (int) ($row['shelf_life_days'] ?? 0),
                'min_remaining_shelf_life_days' => (int) ($row['min_remaining_shelf_life_days'] ?? 0),
                'status' => $row['status'] ?? 'active',
                'barcode' => $row['barcode'] ?? null,
            ],
        );
    }

    public function reconcile(array $sourceRows, ImportContext $context): array
    {
        $codes = array_values(array_unique(array_filter(array_map(
            static fn (array $r): string => (string) ($r['code'] ?? ''),
            $sourceRows,
        ))));

        return [
            'source_count' => count($codes),
            'imported_count' => $codes === [] ? 0 : Product::query()->whereIn('code', $codes)->count(),
        ];
    }

    private function resolvePriceTolerance(): BigDecimal
    {
        try {
            $val = $this->settings->get('tolerance_price_difference');
            if (is_int($val) || is_string($val)) {
                return Rounding::money($val);
            }
        } catch (InvalidArgumentException) {
            // Fall through to default
        }

        return BigDecimal::of('0.01');
    }

    private function resolveVatRate(): BigDecimal
    {
        try {
            $val = $this->settings->get('vat_rate');
            if (is_int($val) || is_string($val)) {
                return BigDecimal::of($val);
            }
        } catch (InvalidArgumentException) {
            // Fall through to default
        }

        return BigDecimal::of('15');
    }

    private function resolveExciseRate(string $exciseCode): BigDecimal
    {
        $asOf = CarbonImmutable::now('Africa/Addis_Ababa')->toDateString();
        $class = ExciseClass::query()->where('code', $exciseCode)->first();
        if ($class === null) {
            return BigDecimal::of('0');
        }

        /** @var ExciseClassRate|null $rate */
        $rate = ExciseClassRate::query()
            ->where('class_id', $class->id)
            ->whereDate('effective_from', '<=', $asOf)
            ->where(static function (Builder $query) use ($asOf): void {
                $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $asOf);
            })
            ->orderByDesc('effective_from')
            ->first();

        return $rate !== null ? BigDecimal::of($rate->rate_pct) : BigDecimal::of('0');
    }
}
