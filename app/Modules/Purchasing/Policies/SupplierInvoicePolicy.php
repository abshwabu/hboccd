<?php

namespace App\Modules\Purchasing\Policies;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use Illuminate\Database\Eloquent\Model;

class SupplierInvoicePolicy
{
    public function __construct(private readonly AccessServiceContract $access) {}

    public function viewAny(User $user): bool
    {
        return $this->access->can($user, 'purchasing.bottler_invoices.view');
    }

    public function view(User $user, Model $record): bool
    {
        return $this->access->can($user, 'purchasing.bottler_invoices.view');
    }

    public function create(User $user): bool
    {
        return $this->access->can($user, 'purchasing.bottler_invoices.create');
    }

    public function update(User $user, Model $record): bool
    {
        return $this->access->can($user, 'purchasing.bottler_invoices.edit');
    }

    public function delete(User $user, Model $record): bool
    {
        return false;
    }
}
