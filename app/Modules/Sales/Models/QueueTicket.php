<?php

namespace App\Modules\Sales\Models;

use App\Models\User;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

/**
 * @property int $id
 * @property int $branch_id
 * @property string $number
 * @property int|null $customer_id
 * @property string|null $walk_in_id_number
 * @property CarbonImmutable $issued_at
 * @property string $status
 * @property int|null $served_by
 * @property CarbonImmutable|null $served_at
 * @property-read User|null $server
 */
class QueueTicket extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string STATUS_WAITING = 'waiting';

    public const string STATUS_SERVING = 'serving';

    public const string STATUS_COMPLETED = 'completed';

    public const string STATUS_CANCELLED = 'cancelled';

    /** @var list<string> */
    public const array STATUSES = [
        self::STATUS_WAITING,
        self::STATUS_SERVING,
        self::STATUS_COMPLETED,
        self::STATUS_CANCELLED,
    ];

    protected $table = 'queue_tickets';

    protected $fillable = [
        'branch_id',
        'number',
        'customer_id',
        'walk_in_id_number',
        'issued_at',
        'status',
        'served_by',
        'served_at',
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $ticket): void {
            if (! in_array($ticket->status, self::STATUSES, true)) {
                throw new InvalidArgumentException("Invalid queue ticket status [{$ticket->status}].");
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
            'served_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function server(): BelongsTo
    {
        return $this->belongsTo(User::class, 'served_by');
    }
}
