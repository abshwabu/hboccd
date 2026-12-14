<?php

namespace App\Modules\Receiving\Models;

use App\Models\User;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * @property int $id
 * @property int $branch_id
 * @property string $document_type
 * @property int $document_id
 * @property string $role_label
 * @property int|null $user_id
 * @property string|null $signer_name
 * @property bool $ticked
 * @property CarbonImmutable $signed_at
 * @property string $method
 * @property-read User|null $user
 */
class DocumentSignoff extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string ROLE_DRIVER = 'driver';

    public const string ROLE_STOREKEEPER = 'storekeeper';

    public const string ROLE_SUPERVISOR = 'supervisor';

    public const string ROLE_GATE_OFFICER = 'gate_officer';

    public const string METHOD_CONFIRMATION_PIN = 'confirmation_pin';

    public const string METHOD_PASSWORD_REENTRY = 'password_reentry';

    public const string METHOD_DRIVER_ACK = 'driver_ack';

    protected $table = 'document_signoffs';

    protected $fillable = [
        'branch_id',
        'document_type',
        'document_id',
        'role_label',
        'user_id',
        'signer_name',
        'ticked',
        'signed_at',
        'method',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ticked' => 'boolean',
            'signed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function document(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
