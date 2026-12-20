<?php

namespace App\Support\Security;

use App\Support\Contracts\FileScannerContract;
use DomainException;
use Illuminate\Http\UploadedFile;

class UploadValidator
{
    /** @var list<string> */
    public const array ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'pdf', 'csv', 'xlsx'];

    /** @var list<string> */
    public const array ALLOWED_MIMES = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'application/pdf',
        'text/csv',
        'text/plain',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ];

    public const int MAX_SIZE_BYTES = 10_485_760; // 10 MB

    public function __construct(
        private readonly FileScannerContract $scanner,
    ) {}

    public function assertValid(UploadedFile $file): void
    {
        $ext = strtolower($file->getClientOriginalExtension());
        if (! in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            throw new DomainException("File extension [.{$ext}] is not permitted.");
        }

        $mime = strtolower((string) $file->getMimeType());
        if ($mime !== '' && ! in_array($mime, self::ALLOWED_MIMES, true)) {
            throw new DomainException("File MIME type [{$mime}] is not permitted.");
        }

        if ($file->getSize() > self::MAX_SIZE_BYTES) {
            throw new DomainException('Uploaded file exceeds the 10 MB maximum size limit.');
        }

        if (! $this->scanner->isClean($file)) {
            throw new DomainException('Uploaded file failed security scan.');
        }
    }
}
