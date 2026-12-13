<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

abstract class DomainEvent implements ShouldDispatchAfterCommit
{
    use Dispatchable;
    use SerializesModels;

    public readonly string $id;

    public readonly CarbonImmutable $occurred_at;

    public function __construct(
        public readonly ?int $branch_id,
        public readonly ?int $user_id,
        public readonly string $source_type,
        public readonly int|string $source_id,
        ?string $id = null,
        ?CarbonImmutable $occurred_at = null,
    ) {
        $this->id = $id ?? (string) Str::uuid();
        $this->occurred_at = $occurred_at ?? CarbonImmutable::now('Africa/Addis_Ababa');
    }

    /**
     * @return array{
     *     id: string,
     *     occurred_at: string,
     *     branch_id: int|null,
     *     user_id: int|null,
     *     source_type: string,
     *     source_id: int|string,
     * }
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'occurred_at' => $this->occurred_at->toIso8601String(),
            'branch_id' => $this->branch_id,
            'user_id' => $this->user_id,
            'source_type' => $this->source_type,
            'source_id' => $this->source_id,
        ];
    }
}
