<?php

namespace App\Modules\Sales\Models;

use App\Models\User;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use App\Support\Contracts\Printable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

/**
 * Gate pass header created at release (full dispatch workflow arrives in Module 10).
 *
 * @property int $id
 * @property int $branch_id
 * @property string $pass_no
 * @property int|null $sales_order_id
 * @property int|null $sales_invoice_id
 * @property int|null $customer_id
 * @property string|null $walk_in_name
 * @property string|null $vehicle_plate
 * @property string $status
 * @property int|null $issued_by
 * @property CarbonImmutable $issued_at
 * @property int|null $exited_by
 * @property CarbonImmutable|null $exited_at
 * @property string|null $notes
 * @property-read SalesOrder|null $order
 * @property-read SalesInvoice|null $invoice
 * @property-read User|null $issuer
 */
class GatePass extends Model implements Printable
{
    use Auditable;
    use BelongsToBranch;

    public const string STATUS_ISSUED = 'issued';

    public const string STATUS_VERIFIED = 'verified';

    public const string STATUS_EXITED = 'exited';

    public const string STATUS_CANCELLED = 'cancelled';

    /** @var list<string> */
    public const array STATUSES = [
        self::STATUS_ISSUED,
        self::STATUS_VERIFIED,
        self::STATUS_EXITED,
        self::STATUS_CANCELLED,
    ];

    protected $table = 'gate_passes';

    protected $fillable = [
        'branch_id',
        'pass_no',
        'sales_order_id',
        'sales_invoice_id',
        'customer_id',
        'walk_in_name',
        'vehicle_plate',
        'status',
        'issued_by',
        'issued_at',
        'exited_by',
        'exited_at',
        'notes',
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $pass): void {
            if (! in_array($pass->status, self::STATUSES, true)) {
                throw new InvalidArgumentException("Invalid gate pass status [{$pass->status}].");
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'issued_at' => 'immutable_datetime',
            'exited_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<SalesOrder, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
    }

    /**
     * @return BelongsTo<SalesInvoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'sales_invoice_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function printTemplate(): string
    {
        return 'sales.gate-pass';
    }

    /**
     * @return array<string, mixed>
     */
    public function toPrintData(): array
    {
        return [
            'pass_no' => $this->pass_no,
            'sales_order_id' => $this->sales_order_id,
            'sales_invoice_id' => $this->sales_invoice_id,
            'customer_id' => $this->customer_id,
            'walk_in_name' => $this->walk_in_name,
            'vehicle_plate' => $this->vehicle_plate,
            'status' => $this->status,
            'issued_at' => $this->issued_at->toIso8601String(),
            'exited_at' => $this->exited_at?->toIso8601String(),
        ];
    }
}
