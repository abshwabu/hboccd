<?php

namespace App\Modules\Receiving\Contracts;

use App\Models\User;
use App\Modules\Receiving\Models\DocumentSignoff;
use App\Modules\Receiving\Models\GoodsReceipt;
use Illuminate\Database\Eloquent\Model;

interface SignoffServiceContract
{
    public function recordDriverSignoff(
        Model $document,
        int $branchId,
        string $driverName,
        bool $ticked,
        User $recordedBy,
    ): DocumentSignoff;

    public function recordUserSignoff(
        Model $document,
        int $branchId,
        string $roleLabel,
        User $signer,
        string $method,
        string $secret,
    ): DocumentSignoff;

    /**
     * @return list<string>
     */
    public function missingSignoffs(GoodsReceipt $grn): array;

    public function assertAllSignoffsComplete(GoodsReceipt $grn): void;
}
