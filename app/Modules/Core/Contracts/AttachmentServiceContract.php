<?php

namespace App\Modules\Core\Contracts;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;

interface AttachmentServiceContract
{
    public function store(
        UploadedFile $file,
        string $attachableType,
        int $attachableId,
        ?int $branchId = null,
        ?User $uploader = null,
    ): Model;
}
