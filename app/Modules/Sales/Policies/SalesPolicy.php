<?php

namespace App\Modules\Sales\Policies;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use Illuminate\Database\Eloquent\Model;

class SalesPolicy
{
    public function __construct(
        private readonly AccessServiceContract $access,
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->access->can($user, 'sales.orders.view')
            || $this->access->can($user, 'sales.invoices.view')
            || $this->access->can($user, 'finance.receipts.view');
    }

    public function view(User $user, Model $model): bool
    {
        $branchId = $this->branchId($model);

        return $this->access->can($user, 'sales.orders.view', $branchId)
            || $this->access->can($user, 'sales.invoices.view', $branchId)
            || $this->access->can($user, 'finance.receipts.view', $branchId);
    }

    public function create(User $user): bool
    {
        return $this->access->can($user, 'sales.orders.create')
            || $this->access->can($user, 'sales.invoices.create')
            || $this->access->can($user, 'finance.receipts.create');
    }

    public function update(User $user, Model $model): bool
    {
        $branchId = $this->branchId($model);

        return $this->access->can($user, 'sales.orders.edit', $branchId)
            || $this->access->can($user, 'sales.invoices.edit', $branchId);
    }

    public function approve(User $user, Model $model): bool
    {
        $branchId = $this->branchId($model);

        return $this->access->can($user, 'sales.orders.approve', $branchId)
            || $this->access->can($user, 'sales.invoices.approve', $branchId);
    }

    public function post(User $user, Model $model): bool
    {
        $branchId = $this->branchId($model);

        return $this->access->can($user, 'sales.invoices.post', $branchId)
            || $this->access->can($user, 'finance.receipts.post', $branchId);
    }

    private function branchId(Model $model): ?int
    {
        $val = $model->getAttribute('branch_id');

        return is_numeric($val) ? (int) $val : null;
    }
}
