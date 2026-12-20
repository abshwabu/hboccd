<?php

namespace App\Support\Security;

use App\Support\Contracts\FileScannerContract;
use Illuminate\Http\UploadedFile;

/**
 * Default built-in upload scanner (can be swapped for ClamAV in production).
 * Rejects PHP tags and executable magic bytes (ELF, MZ/PE, shebang scripts).
 */
class DefaultFileScanner implements FileScannerContract
{
    public function isClean(UploadedFile $file): bool
    {
        $path = $file->getRealPath();
        if ($path === false || ! is_readable($path)) {
            return false;
        }

        $head = (string) file_get_contents($path, false, null, 0, 512);
        if (str_contains($head, '<?php') || str_starts_with($head, "\x7fELF") || str_starts_with($head, 'MZ') || str_starts_with($head, '#!')) {
            return false;
        }

        return true;
    }
}
