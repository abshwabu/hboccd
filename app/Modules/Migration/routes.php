<?php

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Migration\Contracts\ImportRunnerContract;
use App\Modules\Migration\Models\ImportRun;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

Route::middleware(['web', 'auth'])->prefix('admin/imports')->group(function (): void {
    Route::get('/templates/{type}', function (Request $request, string $type, ImportRunnerContract $runner, AccessServiceContract $access): Response {
        $user = $request->user();
        abort_unless($user instanceof User && $access->can($user, 'migration.imports.view'), 403);

        $format = strtolower((string) $request->query('format', 'csv'));
        if ($format === 'xlsx') {
            $tmpPath = $runner->exportTemplateXlsx($type);

            return response()->download($tmpPath, str_replace('.', '_', $type).'_template.xlsx')->deleteFileAfterSend(true);
        }

        $csv = $runner->exportTemplateCsv($type);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.str_replace('.', '_', $type).'_template.csv"',
        ]);
    })->name('migration.imports.template');

    Route::get('/runs/{run}/errors.csv', function (Request $request, ImportRun $run, ImportRunnerContract $runner, AccessServiceContract $access): Response {
        $user = $request->user();
        abort_unless($user instanceof User && $access->can($user, 'migration.imports.view'), 403);

        $csv = $runner->exportErrorsCsv($run);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="import_run_'.$run->id.'_errors.csv"',
        ]);
    })->name('migration.imports.errors');
});
