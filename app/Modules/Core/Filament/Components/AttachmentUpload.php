<?php

namespace App\Modules\Core\Filament\Components;

use App\Modules\Core\Services\AttachmentService;
use Filament\Forms\Components\FileUpload;

/**
 * Reusable Filament private-disk attachment uploader with shared MIME and size validation.
 */
final class AttachmentUpload
{
    public static function make(string $name = 'attachments'): FileUpload
    {
        return FileUpload::make($name)
            ->disk(AttachmentService::DISK)
            ->directory('attachments/uploads')
            ->visibility('private')
            ->acceptedFileTypes(AttachmentService::ALLOWED_MIMES)
            ->maxSize((int) (AttachmentService::MAX_BYTES / 1024))
            ->multiple()
            ->downloadable()
            ->openable();
    }
}
