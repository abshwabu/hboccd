<?php

namespace App\Modules\Core\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AttachmentServiceContract;
use App\Modules\Core\Models\Attachment;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

class AttachmentService implements AttachmentServiceContract
{
    /** @var list<string> */
    public const array ALLOWED_MIMES = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'application/pdf',
    ];

    public const int MAX_BYTES = 10_485_760; // 10 MB

    public const string DISK = 'local';

    public function store(
        UploadedFile $file,
        string $attachableType,
        int $attachableId,
        ?int $branchId = null,
        ?User $uploader = null,
    ): Attachment {
        $mime = (string) ($file->getMimeType() ?? $file->getClientMimeType());

        if (! in_array($mime, self::ALLOWED_MIMES, true)) {
            throw new InvalidArgumentException("Unsupported attachment MIME type [{$mime}].");
        }

        $size = (int) $file->getSize();
        if ($size <= 0 || $size > self::MAX_BYTES) {
            throw new InvalidArgumentException('Attachment size exceeds the 10 MB limit or is empty.');
        }

        $month = CarbonImmutable::now('Africa/Addis_Ababa')->format('Y-m');
        $branchSegment = $branchId !== null ? (string) $branchId : 'global';
        $uuid = (string) Str::uuid();
        $ext = $file->getClientOriginalExtension() ?: ($mime === 'application/pdf' ? 'pdf' : 'jpg');
        $directory = "attachments/{$branchSegment}/{$month}";
        $path = "{$directory}/{$uuid}.{$ext}";

        $rawContents = $file->get();
        Storage::disk(self::DISK)->put($path, $rawContents);

        $thumbnailPath = null;
        if (str_starts_with($mime, 'image/')) {
            $thumbnailPath = $this->generateThumbnail($rawContents, "{$directory}/thumb_{$uuid}.jpg");
        }

        /** @var Attachment $attachment */
        $attachment = Attachment::query()->create([
            'branch_id' => $branchId,
            'attachable_type' => $attachableType,
            'attachable_id' => $attachableId,
            'disk' => self::DISK,
            'path' => $path,
            'thumbnail_path' => $thumbnailPath,
            'original_name' => substr($file->getClientOriginalName(), 0, 255),
            'mime_type' => $mime,
            'size_bytes' => $size,
            'uploaded_by' => $uploader !== null ? $uploader->id : (is_numeric(auth()->id()) ? (int) auth()->id() : null),
        ]);

        return $attachment;
    }

    private function generateThumbnail(string $imageBytes, string $targetPath, int $maxDim = 320): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }

        $source = @imagecreatefromstring($imageBytes);
        if ($source === false) {
            return null;
        }

        $srcW = imagesx($source);
        $srcH = imagesy($source);

        $ratio = min(1, $maxDim / max($srcW, $srcH));
        $dstW = max(1, (int) round($srcW * $ratio));
        $dstH = max(1, (int) round($srcH * $ratio));

        $canvas = imagecreatetruecolor($dstW, $dstH);
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);

        ob_start();
        imagejpeg($canvas, null, 75);
        $thumbBytes = (string) ob_get_clean();

        imagedestroy($canvas);
        imagedestroy($source);

        if ($thumbBytes === '') {
            return null;
        }

        Storage::disk(self::DISK)->put($targetPath, $thumbBytes);

        return $targetPath;
    }
}
