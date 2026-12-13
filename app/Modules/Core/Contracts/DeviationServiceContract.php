<?php

namespace App\Modules\Core\Contracts;

use App\Models\User;
use App\Modules\Core\Exceptions\DeviationRequiredException;
use App\Modules\Core\Models\DeviationLog;
use Illuminate\Database\Eloquent\Model;

interface DeviationServiceContract
{
    public function request(string $process, string $reason, Model $document, ?User $requestedBy = null): DeviationLog;

    public function approve(DeviationLog $deviation, User $approver): DeviationLog;

    public function reject(DeviationLog $deviation, User $approver): DeviationLog;

    /**
     * @throws DeviationRequiredException
     */
    public function require(string $process, Model $document): DeviationLog;
}
