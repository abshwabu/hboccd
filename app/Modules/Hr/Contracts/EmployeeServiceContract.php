<?php

namespace App\Modules\Hr\Contracts;

use App\Models\User;
use App\Modules\Hr\Models\Employee;

interface EmployeeServiceContract
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Employee;

    /**
     * Terminate an employee (never delete) and deactivate their linked ERP user.
     */
    public function terminate(Employee $employee, User $actor, ?string $reason = null): Employee;

    /**
     * Link an employee record to an ERP user account.
     */
    public function linkUser(Employee $employee, User $user, User $actor): Employee;

    /**
     * Only HR Officer and Owner/General Manager may view sensitive fields (ID, pay, bank, pension).
     */
    public function canViewSensitive(User $user, ?int $branchId = null): bool;

    /**
     * Serialize an employee for a viewer, redacting sensitive fields unless authorised.
     *
     * @return array<string, mixed>
     */
    public function serializeForViewer(Employee $employee, User $viewer): array;
}
