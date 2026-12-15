<?php

namespace App\Modules\Hr\Services;

use App\Modules\Hr\Contracts\OperatorLicenceCheck;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Facades\DB;

class RealOperatorLicenceCheck implements OperatorLicenceCheck
{
    public function hasValidLicence(int $userId, string $type, ?CarbonInterface $asOf = null): bool
    {
        $date = ($asOf !== null ? CarbonImmutable::instance($asOf) : CarbonImmutable::now('Africa/Addis_Ababa'))->toDateString();

        return DB::table('licences')
            ->join('employees', 'employees.id', '=', 'licences.employee_id')
            ->where('employees.user_id', $userId)
            ->where('employees.status', '!=', 'terminated')
            ->where('licences.type', $type)
            ->where('licences.status', 'active')
            ->where('licences.expires_on', '>=', $date)
            ->exists();
    }

    public function assertValidLicence(int $userId, string $type, ?CarbonInterface $asOf = null): void
    {
        if (! $this->hasValidLicence($userId, $type, $asOf)) {
            throw new DomainException("User #{$userId} does not hold a valid, unexpired [{$type}] licence.");
        }
    }

    public function expiringLicences(int $branchId, int $withinDays = 30, ?CarbonInterface $asOf = null): array
    {
        $today = $asOf !== null ? CarbonImmutable::instance($asOf) : CarbonImmutable::now('Africa/Addis_Ababa');
        $cutoff = $today->addDays($withinDays)->toDateString();

        return DB::table('licences')
            ->join('employees', 'employees.id', '=', 'licences.employee_id')
            ->where('licences.branch_id', $branchId)
            ->where('licences.status', 'active')
            ->where('licences.expires_on', '<=', $cutoff)
            ->orderBy('licences.expires_on')
            ->get(['licences.id', 'licences.employee_id', 'employees.employee_no', 'employees.full_name', 'licences.type', 'licences.number', 'licences.expires_on'])
            ->map(static fn (object $r): array => [
                'licence_id' => (int) $r->id,
                'employee_id' => (int) $r->employee_id,
                'employee_no' => (string) $r->employee_no,
                'full_name' => (string) $r->full_name,
                'type' => (string) $r->type,
                'number' => (string) $r->number,
                'expires_on' => (string) $r->expires_on,
            ])->values()->all();
    }
}
