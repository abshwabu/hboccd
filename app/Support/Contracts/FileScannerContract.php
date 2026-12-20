<?php

namespace App\Support\Contracts;

use Illuminate\Http\UploadedFile;

interface FileScannerContract
{
    /**
     * Scan an uploaded file for malware or disallowed executable signatures.
     * Returns true if clean, false if rejected.
     */
    public function isClean(UploadedFile $file): bool;
}
