<?php

namespace App\Modules\Parties\Imports;

use App\Modules\Migration\Contracts\ImportDefinition;
use App\Modules\Migration\DTOs\ImportContext;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Route;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CustomersImportDefinition extends ImportDefinition
{
    public function type(): string
    {
        return 'parties.customers';
    }

    public function label(): string
    {
        return 'Customers (Accounts & Terms)';
    }

    public function isBranchScoped(): bool
    {
        return true;
    }

    public function headers(): array
    {
        return [
            'code',
            'name',
            'type',
            'id_number',
            'license_no',
            'phone',
            'address',
            'route_code',
            'status',
            'price_tier_code',
            'credit_limit',
            'terms_days',
            'notes',
        ];
    }

    public function sampleRow(): array
    {
        return [
            'code' => 'CUST-SHA-001',
            'name' => 'Shashemene Supermart',
            'type' => Customer::TYPE_ACCOUNT,
            'id_number' => 'ETH-ID-1001',
            'license_no' => 'LIC-2026-001',
            'phone' => '+251911000001',
            'address' => 'Main Road, Shashemene',
            'route_code' => 'SHA-R01',
            'status' => Customer::STATUS_ACTIVE,
            'price_tier_code' => '',
            'credit_limit' => '50000.00',
            'terms_days' => 14,
            'notes' => '',
        ];
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:60'],
            'name' => ['required', 'string', 'max:200'],
            'type' => ['required', 'in:account,other_party'],
            'status' => ['nullable', 'in:pending,active,blocked,closed'],
            'credit_limit' => ['nullable', 'numeric', 'min:0'],
            'terms_days' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function naturalKey(array $row): string
    {
        return strtoupper((string) ($row['code'] ?? ''));
    }

    public function rowToModel(array $row, ImportContext $context): Model
    {
        $routeId = null;
        if (($row['route_code'] ?? null) !== null) {
            $routeId = Route::query()->where('code', (string) $row['route_code'])->value('id');
        }

        $priceTierId = null;
        if (($row['price_tier_code'] ?? null) !== null) {
            $rawTierId = DB::table('price_lists')
                ->where('channel', 'tier')
                ->where('tier_code', (string) $row['price_tier_code'])
                ->value('id');
            $priceTierId = is_numeric($rawTierId) ? (int) $rawTierId : null;
        }

        return Customer::query()->updateOrCreate(
            [
                'branch_id' => $context->branchId,
                'code' => (string) $row['code'],
            ],
            [
                'name' => (string) $row['name'],
                'type' => (string) $row['type'],
                'id_number' => $row['id_number'] ?? null,
                'license_no' => $row['license_no'] ?? null,
                'phone' => $row['phone'] ?? null,
                'address' => $row['address'] ?? null,
                'route_id' => is_numeric($routeId) ? (int) $routeId : null,
                'status' => $row['status'] ?? Customer::STATUS_PENDING,
                'price_tier_id' => $priceTierId,
                'credit_limit' => (string) Rounding::money((string) ($row['credit_limit'] ?? '0.00')),
                'terms_days' => (int) ($row['terms_days'] ?? 0),
                'notes' => $row['notes'] ?? null,
            ],
        );
    }

    public function reconcile(array $sourceRows, ImportContext $context): array
    {
        $sourceLimitTotal = BigDecimal::of('0.00');
        $codes = [];

        foreach ($sourceRows as $row) {
            $code = (string) ($row['code'] ?? '');
            if ($code !== '') {
                $codes[$code] = Rounding::money((string) ($row['credit_limit'] ?? '0.00'));
            }
        }

        foreach ($codes as $limit) {
            $sourceLimitTotal = $sourceLimitTotal->plus($limit);
        }

        $importedLimitTotal = BigDecimal::of('0.00');
        $imported = $codes === [] ? collect() : Customer::query()->whereIn('code', array_keys($codes))->get();
        foreach ($imported as $customer) {
            $importedLimitTotal = $importedLimitTotal->plus(Rounding::money($customer->credit_limit));
        }

        return [
            'source_count' => count($codes),
            'imported_count' => $imported->count(),
            'source_credit_limit_total' => (string) Rounding::money($sourceLimitTotal),
            'imported_credit_limit_total' => (string) Rounding::money($importedLimitTotal),
        ];
    }
}
