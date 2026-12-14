<?php

namespace App\Modules\Receiving\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Receiving\Contracts\ChecklistServiceContract;
use App\Modules\Receiving\DTOs\ChecklistStatusDTO;
use App\Modules\Receiving\Models\ChecklistRun;
use App\Modules\Receiving\Models\ChecklistTemplate;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class ChecklistService implements ChecklistServiceContract
{
    public function __construct(
        private readonly AccessServiceContract $access,
    ) {}

    public function recordRun(
        string $templateCode,
        Model $subject,
        int $branchId,
        array $answers,
        User $user,
    ): ChecklistStatusDTO {
        $canComplete = $this->access->can($user, 'receiving.checklists.create', $branchId)
            || $this->access->can($user, 'receiving.goods_receipts.create', $branchId)
            || ($templateCode === 'day_closing' && (
                $this->access->can($user, 'finance.receipts.create', $branchId)
                || $this->access->can($user, 'sales.orders.approve', $branchId)
            ));

        if (! $canComplete) {
            throw new AuthorizationException('You do not have permission to complete checklists.');
        }

        $template = $this->resolveTemplate($templateCode);
        $normalized = $this->normalizeAnswers($template, $answers);
        [$missingKeys, $missingLabels] = $this->evaluateMissing($template, $normalized);
        $isComplete = $missingKeys === [];
        $now = CarbonImmutable::now('Africa/Addis_Ababa');

        /** @var ChecklistRun $run */
        $run = DB::transaction(function () use ($template, $subject, $branchId, $normalized, $isComplete, $user, $now): ChecklistRun {
            return ChecklistRun::withoutGlobalScopes()->updateOrCreate(
                [
                    'template_id' => $template->id,
                    'subject_type' => $subject->getMorphClass(),
                    'subject_id' => $subject->getKey(),
                ],
                [
                    'branch_id' => $branchId,
                    'answers' => $normalized,
                    'is_complete' => $isComplete,
                    'completed_by' => $isComplete ? $user->id : null,
                    'completed_at' => $isComplete ? $now : null,
                ],
            );
        });

        return new ChecklistStatusDTO(
            runId: $run->id,
            templateCode: $template->code,
            templateName: $template->name,
            isComplete: $run->is_complete,
            missingMandatoryKeys: $missingKeys,
            missingMandatoryLabels: $missingLabels,
            answers: $normalized,
            completedBy: $run->completed_by,
            completedAt: $run->completed_at,
        );
    }

    public function status(string $templateCode, Model $subject): ChecklistStatusDTO
    {
        $template = $this->resolveTemplate($templateCode);

        /** @var ChecklistRun|null $run */
        $run = ChecklistRun::withoutGlobalScopes()
            ->where('template_id', $template->id)
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->first();

        /** @var array<string, array{checked: bool, note: string|null}> $answers */
        $answers = $run !== null ? $run->answers : [];
        [$missingKeys, $missingLabels] = $this->evaluateMissing($template, $answers);

        return new ChecklistStatusDTO(
            runId: $run?->id,
            templateCode: $template->code,
            templateName: $template->name,
            isComplete: $run !== null && $missingKeys === [],
            missingMandatoryKeys: $missingKeys,
            missingMandatoryLabels: $missingLabels,
            answers: $answers,
            completedBy: $run?->completed_by,
            completedAt: $run?->completed_at,
        );
    }

    public function isComplete(string $templateCode, Model $subject): bool
    {
        return $this->status($templateCode, $subject)->isComplete;
    }

    public function assertComplete(string $templateCode, Model $subject): void
    {
        $status = $this->status($templateCode, $subject);

        if ($status->isComplete) {
            return;
        }

        $missing = implode('; ', $status->missingMandatoryLabels);

        throw new DomainException(
            "Checklist [{$status->templateName}] is incomplete. Tick all mandatory items before proceeding: {$missing}."
        );
    }

    private function resolveTemplate(string $templateCode): ChecklistTemplate
    {
        $template = ChecklistTemplate::query()
            ->where('code', $templateCode)
            ->where('is_active', true)
            ->first();

        if ($template === null) {
            throw new DomainException("Active checklist template [{$templateCode}] not found.");
        }

        return $template;
    }

    /**
     * @param  array<string, bool|array{checked?: bool, note?: string|null}>  $answers
     * @return array<string, array{checked: bool, note: string|null}>
     */
    private function normalizeAnswers(ChecklistTemplate $template, array $answers): array
    {
        $normalized = [];
        foreach ($template->items as $item) {
            $key = $item['key'];
            if ($key === '') {
                continue;
            }

            $raw = $answers[$key] ?? false;

            if (is_array($raw)) {
                $checked = (bool) ($raw['checked'] ?? false);
                $note = isset($raw['note']) && trim((string) $raw['note']) !== ''
                    ? trim((string) $raw['note'])
                    : null;
            } else {
                $checked = (bool) $raw;
                $note = null;
            }

            $normalized[$key] = [
                'checked' => $checked,
                'note' => $note,
            ];
        }

        return $normalized;
    }

    /**
     * @param  array<string, array{checked: bool, note: string|null}>  $answers
     * @return array{0: list<string>, 1: list<string>}
     */
    private function evaluateMissing(ChecklistTemplate $template, array $answers): array
    {
        $missingKeys = [];
        $missingLabels = [];

        foreach ($template->mandatoryItems() as $item) {
            $key = $item['key'];
            $label = $item['label'];
            $checked = (bool) ($answers[$key]['checked'] ?? false);

            if (! $checked) {
                $missingKeys[] = $key;
                $missingLabels[] = $label;
            }
        }

        return [$missingKeys, $missingLabels];
    }
}
