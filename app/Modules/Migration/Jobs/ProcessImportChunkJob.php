<?php

namespace App\Modules\Migration\Jobs;

use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Migration\Contracts\ImportRegistryContract;
use App\Modules\Migration\DTOs\ImportContext;
use App\Modules\Migration\DTOs\ImportRowIssue;
use App\Modules\Migration\Models\ImportError;
use App\Modules\Migration\Models\ImportRun;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

class ProcessImportChunkJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * @param  list<array{row_number: int, data: array<string, string|null>}>  $chunkRows
     */
    public function __construct(
        public readonly int $runId,
        public readonly string $type,
        public readonly array $chunkRows,
        public readonly ?int $branchId,
        public readonly ?int $userId,
    ) {}

    public function handle(ImportRegistryContract $registry, BranchContextContract $branchContext): void
    {
        $definition = $registry->get($this->type);
        $context = new ImportContext(
            runId: $this->runId,
            branchId: $this->branchId,
            userId: $this->userId,
            mode: ImportRun::MODE_COMMIT,
        );

        if ($this->branchId !== null) {
            $branchContext->setBranch($this->branchId);
        }

        try {
            DB::transaction(function () use ($definition, $context): void {
                foreach ($this->chunkRows as $entry) {
                    $definition->rowToModel($entry['data'], $context);
                }
            });

            ImportRun::query()
                ->where('id', $this->runId)
                ->increment('ok_rows', count($this->chunkRows));
        } catch (Throwable $e) {
            $firstRow = $this->chunkRows[0]['row_number'] ?? 0;

            ImportError::query()->create([
                'run_id' => $this->runId,
                'row_number' => $firstRow,
                'column' => null,
                'severity' => ImportRowIssue::SEVERITY_ERROR,
                'message' => 'Chunk rolled back: '.$e->getMessage(),
                'raw' => ['chunk_size' => count($this->chunkRows), 'first_row' => $firstRow],
            ]);

            ImportRun::query()
                ->where('id', $this->runId)
                ->increment('error_rows', count($this->chunkRows));
        }
    }
}
