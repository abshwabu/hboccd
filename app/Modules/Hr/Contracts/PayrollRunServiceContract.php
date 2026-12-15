<?php

namespace App\Modules\Hr\Contracts;

use App\Models\User;
use App\Modules\Hr\Models\HrShortageRecovery;
use App\Modules\Hr\Models\PayrollRun;

interface PayrollRunServiceContract
{
    public function approveShortageRecovery(HrShortageRecovery $recovery, User $approver): HrShortageRecovery;

    public function calculateRun(int $branchId, string $period, string $payDate, User $proposer): PayrollRun;

    public function approveRun(PayrollRun $run, User $approver): PayrollRun;

    public function postRun(PayrollRun $run, User $actor): PayrollRun;
}
