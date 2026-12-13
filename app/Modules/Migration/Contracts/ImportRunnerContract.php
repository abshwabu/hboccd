<?php

namespace App\Modules\Migration\Contracts;

use App\Models\User;
use App\Modules\Migration\Models\ImportRun;

interface ImportRunnerContract
{
    public function dryRun(string $type, string $filePath, ?User $user = null, ?int $branchId = null): ImportRun;

    public function commit(string $type, string $filePath, ?User $user = null, ?int $branchId = null): ImportRun;

    public function exportTemplateCsv(string $type): string;

    public function exportTemplateXlsx(string $type): string;

    public function exportErrorsCsv(ImportRun $run): string;
}
