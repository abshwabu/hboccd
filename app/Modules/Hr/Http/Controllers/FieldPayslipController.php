<?php

namespace App\Modules\Hr\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\PayrollRun;
use App\Modules\Hr\Models\Payslip;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FieldPayslipController extends Controller
{
    /**
     * Read-only self-view of the authenticated employee's own posted payslips.
     */
    public function myPayslips(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $employee = Employee::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->first();

        if ($employee === null) {
            return response()->json(['data' => []]);
        }

        $postedRunIds = PayrollRun::withoutGlobalScopes()
            ->where('status', PayrollRun::STATUS_POSTED)
            ->pluck('id')
            ->all();

        $slips = Payslip::withoutGlobalScopes()
            ->where('employee_id', $employee->id)
            ->whereIn('payroll_run_id', $postedRunIds)
            ->orderByDesc('id')
            ->limit(24)
            ->get();

        return response()->json([
            'data' => $slips->map(static fn (Payslip $s): array => $s->toPrintData())->values()->all(),
        ]);
    }
}
