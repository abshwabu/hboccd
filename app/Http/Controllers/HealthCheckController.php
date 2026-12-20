<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class HealthCheckController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $dbOk = true;
        $failedJobs = 0;

        try {
            DB::select('SELECT 1');
            $failedJobs = DB::table('failed_jobs')->count();
        } catch (Throwable) {
            $dbOk = false;
        }

        $freeBytes = @disk_free_space(storage_path());
        $diskFreeMb = is_numeric($freeBytes) ? (int) floor($freeBytes / 1048576) : 0;

        $healthy = $dbOk && $diskFreeMb > 100;

        return response()->json([
            'status' => $healthy ? 'ok' : 'degraded',
            'database' => $dbOk ? 'ok' : 'fail',
            'disk_free_mb' => $diskFreeMb,
            'failed_jobs_count' => $failedJobs,
            'timestamp' => now()->toIso8601String(),
        ], $healthy ? 200 : 503);
    }
}
