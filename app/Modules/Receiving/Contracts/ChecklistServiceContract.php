<?php

namespace App\Modules\Receiving\Contracts;

use App\Models\User;
use App\Modules\Receiving\DTOs\ChecklistStatusDTO;
use Illuminate\Database\Eloquent\Model;

interface ChecklistServiceContract
{
    /**
     * Record or update checklist answers for a document/subject.
     *
     * @param  array<string, bool|array{checked?: bool, note?: string|null}>  $answers
     */
    public function recordRun(
        string $templateCode,
        Model $subject,
        int $branchId,
        array $answers,
        User $user,
    ): ChecklistStatusDTO;

    /**
     * Inspect current checklist completion status for a subject.
     */
    public function status(string $templateCode, Model $subject): ChecklistStatusDTO;

    /**
     * Return true iff a run exists for the subject and every mandatory item is ticked.
     */
    public function isComplete(string $templateCode, Model $subject): bool;

    /**
     * Guard a document state transition: throws DomainException if the required checklist
     * has not been completed or any mandatory item is unticked.
     */
    public function assertComplete(string $templateCode, Model $subject): void;
}
