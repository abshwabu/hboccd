<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Contracts\DocumentNumberContract;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\DocumentSequence;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class DocumentNumberService implements DocumentNumberContract
{
    public function __construct(private readonly BranchContextContract $branchContext) {}

    public function next(string $type, ?int $branchId = null): string
    {
        $this->branchContext->assertWritable();

        $effectiveBranchId = $branchId ?? $this->branchContext->currentBranchId();

        if ($effectiveBranchId === null) {
            throw new InvalidArgumentException("A branch_id is required to generate a [{$type}] document number.");
        }

        return DB::transaction(function () use ($type, $effectiveBranchId): string {
            /** @var Branch|null $branch */
            $branch = Branch::query()->find($effectiveBranchId);

            if ($branch === null) {
                throw new InvalidArgumentException("Branch [{$effectiveBranchId}] does not exist.");
            }

            /** @var DocumentSequence|null $sequence */
            $sequence = DocumentSequence::query()
                ->where('branch_id', $effectiveBranchId)
                ->where('type', $type)
                ->lockForUpdate()
                ->first();

            if ($sequence === null) {
                throw new InvalidArgumentException("Document sequence [{$type}] is not configured for branch [{$branch->code}].");
            }

            $current = $sequence->next_number;
            $formatted = $sequence->formatNumber($branch->code, $current);

            $sequence->next_number = $current + 1;
            $sequence->save();

            DB::table('document_numbers')->insert([
                'branch_id' => $effectiveBranchId,
                'type' => $type,
                'sequence_number' => $current,
                'formatted_number' => $formatted,
                'issued_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
            ]);

            return $formatted;
        }, 5);
    }
}
