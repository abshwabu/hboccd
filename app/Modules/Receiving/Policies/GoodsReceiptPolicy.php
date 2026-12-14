<?php

namespace App\Modules\Receiving\Policies;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use Illuminate\Database\Eloquent\Model;

class GoodsReceiptPolicy
{
    public function __construct(private readonly AccessServiceContract $access) {}

    public function viewAny(User $user): bool
    {
        return $this->access->can($user, 'receiving.goods_receipts.view');
    }

    public function view(User $user, Model $record): bool
    {
        return $this->access->can($user, 'receiving.goods_receipts.view');
    }

    public function create(User $user): bool
    {
        return $this->access->can($user, 'receiving.goods_receipts.create');
    }

    public function update(User $user, Model $record): bool
    {
        return $this->access->can($user, 'receiving.goods_receipts.edit');
    }

    public function delete(User $user, Model $record): bool
    {
        return false;
    }
}
