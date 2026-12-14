<?php

namespace App\Modules\Receiving\DTOs;

use Carbon\CarbonImmutable;

final readonly class ChecklistStatusDTO
{
    /**
     * @param  list<string>  $missingMandatoryKeys
     * @param  list<string>  $missingMandatoryLabels
     * @param  array<string, array{checked: bool, note: string|null}>  $answers
     */
    public function __construct(
        public ?int $runId,
        public string $templateCode,
        public string $templateName,
        public bool $isComplete,
        public array $missingMandatoryKeys,
        public array $missingMandatoryLabels,
        public array $answers,
        public ?int $completedBy,
        public ?CarbonImmutable $completedAt,
    ) {}
}
