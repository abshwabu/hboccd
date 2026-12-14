<?php

namespace App\Modules\Warehouse\DTOs;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

final readonly class StockDocumentRef
{
    public function __construct(
        public string $documentType,
        public int $documentId,
        public string $documentNo,
        public ?int $userId = null,
        public ?string $reason = null,
        public ?CarbonInterface $postedAt = null,
    ) {}

    public static function fromModel(
        Model $document,
        string $documentNo,
        ?User $user = null,
        ?string $reason = null,
        ?CarbonInterface $postedAt = null,
    ): self {
        return new self(
            documentType: $document->getMorphClass(),
            documentId: (int) $document->getKey(),
            documentNo: $documentNo,
            userId: $user?->id,
            reason: $reason,
            postedAt: $postedAt,
        );
    }
}
