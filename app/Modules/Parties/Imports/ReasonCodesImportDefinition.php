<?php

namespace App\Modules\Parties\Imports;

use App\Modules\Migration\Contracts\ImportDefinition;
use App\Modules\Migration\DTOs\ImportContext;
use App\Modules\Parties\Models\ReasonCode;
use Illuminate\Database\Eloquent\Model;

class ReasonCodesImportDefinition extends ImportDefinition
{
    public function type(): string
    {
        return 'parties.reason_codes';
    }

    public function label(): string
    {
        return 'Reason Codes';
    }

    public function headers(): array
    {
        return ['type', 'code', 'label'];
    }

    public function sampleRow(): array
    {
        return [
            'type' => ReasonCode::TYPE_STOCK_COUNT,
            'code' => 'A',
            'label' => 'Counting error',
        ];
    }

    public function rules(): array
    {
        return [
            'type' => ['required', 'in:stock_count,short_pick,adjustment,loss'],
            'code' => ['required', 'string', 'max:30'],
            'label' => ['required', 'string', 'max:200'],
        ];
    }

    public function naturalKey(array $row): string
    {
        return strtolower((string) ($row['type'] ?? '')).'|'.strtoupper((string) ($row['code'] ?? ''));
    }

    public function rowToModel(array $row, ImportContext $context): Model
    {
        return ReasonCode::query()->updateOrCreate(
            [
                'type' => (string) $row['type'],
                'code' => (string) $row['code'],
            ],
            [
                'label' => (string) $row['label'],
                'is_active' => true,
            ],
        );
    }
}
