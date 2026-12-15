<?php

namespace App\Modules\Finance\Models;

use App\Support\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $event_key
 * @property int|null $branch_id
 * @property int $debit_account_id
 * @property int $credit_account_id
 * @property array<string, mixed>|null $params
 */
class AccountMapping extends Model
{
    use Auditable;

    protected $table = 'account_mappings';

    protected $fillable = [
        'event_key',
        'branch_id',
        'debit_account_id',
        'credit_account_id',
        'params',
    ];

    protected function casts(): array
    {
        return [
            'params' => 'array',
        ];
    }
}
