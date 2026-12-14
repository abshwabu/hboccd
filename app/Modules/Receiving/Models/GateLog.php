<?php

namespace App\Modules\Receiving\Models;

use App\Models\User;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $branch_id
 * @property string $gate_log_no
 * @property CarbonImmutable $arrived_at
 * @property string $truck_plate
 * @property string $driver_name
 * @property string $driver_id_number
 * @property string|null $load_number
 * @property string|null $seal_number
 * @property array<string, bool> $documents_received
 * @property int|null $po_id
 * @property string $status
 * @property int $security_user_id
 * @property CarbonImmutable|null $admitted_at
 * @property CarbonImmutable|null $offloading_started_at
 * @property CarbonImmutable|null $released_at
 * @property string|null $client_uuid
 * @property string|null $notes
 * @property-read User $securityUser
 */
class GateLog extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string STATUS_ARRIVED = 'arrived';

    public const string STATUS_ADMITTED = 'admitted';

    public const string STATUS_OFFLOADING = 'offloading';

    public const string STATUS_RELEASED = 'released';

    /**
     * Mandatory documents that must be flagged before a truck can be admitted.
     *
     * @var list<string>
     */
    public const array REQUIRED_DOCUMENTS = [
        'delivery_note',
        'bottler_invoice',
    ];

    protected $table = 'gate_logs';

    protected $fillable = [
        'branch_id',
        'gate_log_no',
        'arrived_at',
        'truck_plate',
        'driver_name',
        'driver_id_number',
        'load_number',
        'seal_number',
        'documents_received',
        'po_id',
        'status',
        'security_user_id',
        'admitted_at',
        'offloading_started_at',
        'released_at',
        'client_uuid',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'arrived_at' => 'immutable_datetime',
            'documents_received' => 'array',
            'admitted_at' => 'immutable_datetime',
            'offloading_started_at' => 'immutable_datetime',
            'released_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function securityUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'security_user_id');
    }

    public function hasRequiredDocuments(): bool
    {
        foreach (self::REQUIRED_DOCUMENTS as $docKey) {
            if (! (bool) ($this->documents_received[$docKey] ?? false)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<string>
     */
    public function missingRequiredDocuments(): array
    {
        $missing = [];
        foreach (self::REQUIRED_DOCUMENTS as $docKey) {
            if (! (bool) ($this->documents_received[$docKey] ?? false)) {
                $missing[] = $docKey;
            }
        }

        return $missing;
    }
}
