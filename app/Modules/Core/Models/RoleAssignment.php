<?php

namespace App\Modules\Core\Models;

use App\Models\User;
use App\Support\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Permission\Models\Role;

/**
 * Branch-scoped role assignment (branch_id = null grants the role across all branches).
 *
 * @property int $id
 * @property int $user_id
 * @property int $role_id
 * @property int|null $branch_id
 */
class RoleAssignment extends Model
{
    use Auditable;

    protected $table = 'role_assignments';

    protected $fillable = [
        'user_id',
        'role_id',
        'branch_id',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
