<?php

namespace App\Modules\Migration\Services;

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Migration\Contracts\ImportDefinition;
use App\Modules\Migration\Contracts\ImportRegistryContract;
use App\Modules\Migration\Contracts\ImportRunnerContract;
use App\Modules\Migration\DTOs\ImportContext;
use App\Modules\Migration\DTOs\ImportRowIssue;
use App\Modules\Migration\Jobs\ProcessImportChunkJob;
use App\Modules\Migration\Models\ImportError;
use App\Modules\Migration\Models\ImportRun;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ImportRunnerService implements ImportRunnerContract
{
    public function __construct(
        private readonly ImportRegistryContract $registry,
        private readonly SpreadsheetReader $reader,
        private readonly BranchContextContract $branchContext,
    ) {}

    public function dryRun(string $type, string $filePath, ?User $user = null, ?int $branchId = null): ImportRun
    {
        return $this->execute($type, $filePath, ImportRun::MODE_DRY_RUN, $user, $branchId);
    }

    public function commit(string $type, string $filePath, ?User $user = null, ?int $branchId = null): ImportRun
    {
        return $this->execute($type, $filePath, ImportRun::MODE_COMMIT, $user, $branchId);
    }

    public function exportTemplateCsv(string $type): string
    {
        $definition = $this->registry->get($type);
        $headers = $definition->headers();
        $sample = $definition->sampleRow();

        $sampleValues = array_map(
            static fn (string $header): string => isset($sample[$header]) ? (string) $sample[$header] : '',
            $headers,
        );

        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            return '';
        }

        fputcsv($handle, $headers);
        fputcsv($handle, $sampleValues);
        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    public function exportTemplateXlsx(string $type): string
    {
        $definition = $this->registry->get($type);
        $headers = $definition->headers();
        $sample = $definition->sampleRow();

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();

        foreach ($headers as $colIndex => $header) {
            $colLetter = Coordinate::stringFromColumnIndex($colIndex + 1);
            $sheet->setCellValue("{$colLetter}1", $header);
            $sheet->setCellValue("{$colLetter}2", $sample[$header] ?? '');
        }

        $tmpPath = sys_get_temp_dir().'/import_template_'.str_replace('.', '_', $type).'_'.uniqid().'.xlsx';
        $writer = new Xlsx($spreadsheet);
        $writer->save($tmpPath);

        return $tmpPath;
    }

    public function exportErrorsCsv(ImportRun $run): string
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            return '';
        }

        fputcsv($handle, ['row_number', 'severity', 'column', 'message', 'raw_json']);

        foreach ($run->errors()->get() as $error) {
            fputcsv($handle, [
                (string) $error->row_number,
                $error->severity,
                $error->column ?? '',
                $error->message,
                json_encode($error->raw ?? [], JSON_UNESCAPED_SLASHES) ?: '{}',
            ]);
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    private function execute(string $type, string $filePath, string $mode, ?User $user, ?int $branchId): ImportRun
    {
        $definition = $this->registry->get($type);
        $resolvedBranchId = $branchId ?? ($definition->isBranchScoped() ? $this->branchContext->currentBranchId() : null);

        if ($resolvedBranchId !== null) {
            $this->branchContext->setBranch($resolvedBranchId);
        }

        $rows = $this->reader->read($filePath);
        $allRowData = array_map(static fn (array $entry): array => $entry['data'], $rows);

        /** @var ImportRun $run */
        $run = ImportRun::query()->create([
            'branch_id' => $resolvedBranchId,
            'type' => $type,
            'file_path' => $filePath,
            'mode' => $mode,
            'status' => ImportRun::STATUS_PROCESSING,
            'total_rows' => count($rows),
            'ok_rows' => 0,
            'error_rows' => 0,
            'started_by' => $user?->id,
        ]);

        $context = new ImportContext(
            runId: $run->id,
            branchId: $resolvedBranchId,
            userId: $user?->id,
            mode: $mode,
        );

        [$validRows, $validationErrorRowCount, $warningCount] = $this->validateRows($definition, $run, $rows, $allRowData, $context);

        if ($mode === ImportRun::MODE_DRY_RUN) {
            $preview = array_slice(
                array_map(static fn (array $r): array => ['row_number' => $r['row_number'], 'data' => $r['data']], $rows),
                0,
                25,
            );

            $run->forceFill([
                'status' => ImportRun::STATUS_VALIDATED,
                'ok_rows' => count($validRows),
                'error_rows' => $validationErrorRowCount,
                'finished_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
                'summary' => [
                    'warning_count' => $warningCount,
                    'preview' => $preview,
                ],
            ])->save();

            return $run->refresh();
        }

        // Commit mode: record validation errors up front, then dispatch valid rows in chunked transactional jobs
        if ($validationErrorRowCount > 0) {
            $run->forceFill(['error_rows' => $validationErrorRowCount])->save();
        }

        $chunks = array_chunk($validRows, max(1, $definition->chunkSize()));
        foreach ($chunks as $chunk) {
            ProcessImportChunkJob::dispatchSync(
                runId: $run->id,
                type: $type,
                chunkRows: $chunk,
                branchId: $resolvedBranchId,
                userId: $user?->id,
            );
        }

        $run->refresh();
        $reconciliation = $definition->reconcile(
            array_map(static fn (array $r): array => $r['data'], $validRows),
            $context,
        );

        $finalStatus = $run->error_rows > 0
            ? ($run->ok_rows > 0 ? ImportRun::STATUS_COMPLETED_WITH_ERRORS : ImportRun::STATUS_FAILED)
            : ImportRun::STATUS_COMPLETED;

        $run->forceFill([
            'status' => $finalStatus,
            'finished_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
            'summary' => [
                'warning_count' => $warningCount,
                'chunks' => count($chunks),
                'reconciliation' => $reconciliation,
            ],
        ])->save();

        return $run->refresh();
    }

    /**
     * @param  list<array{row_number: int, data: array<string, string|null>}>  $rows
     * @param  list<array<string, string|null>>  $allRowData
     * @return array{0: list<array{row_number: int, data: array<string, string|null>}>, 1: int, 2: int}
     */
    private function validateRows(
        ImportDefinition $definition,
        ImportRun $run,
        array $rows,
        array $allRowData,
        ImportContext $context,
    ): array {
        $validRows = [];
        $errorRowCount = 0;
        $warningCount = 0;
        $rules = $definition->rules();

        foreach ($rows as $entry) {
            $rowNumber = $entry['row_number'];
            $data = $entry['data'];
            $rowHasBlockingError = false;

            $validator = Validator::make($data, $rules);
            if ($validator->fails()) {
                $rowHasBlockingError = true;
                foreach ($validator->errors()->messages() as $column => $messages) {
                    foreach ($messages as $message) {
                        ImportError::query()->create([
                            'run_id' => $run->id,
                            'row_number' => $rowNumber,
                            'column' => $column,
                            'severity' => ImportRowIssue::SEVERITY_ERROR,
                            'message' => $message,
                            'raw' => $data,
                        ]);
                    }
                }
            }

            $issues = $definition->dataQualityChecks($data, $context, $allRowData);
            foreach ($issues as $issue) {
                if ($issue->severity === ImportRowIssue::SEVERITY_ERROR) {
                    $rowHasBlockingError = true;
                } else {
                    $warningCount++;
                }

                ImportError::query()->create([
                    'run_id' => $run->id,
                    'row_number' => $rowNumber,
                    'column' => $issue->column,
                    'severity' => $issue->severity,
                    'message' => $issue->message,
                    'raw' => $data,
                ]);
            }

            if ($rowHasBlockingError) {
                $errorRowCount++;
            } else {
                $validRows[] = $entry;
            }
        }

        return [$validRows, $errorRowCount, $warningCount];
    }
}
