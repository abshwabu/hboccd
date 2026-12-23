<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CodeGenerator
{
    /**
     * Generate a clean, unique code from a human-readable name/label.
     */
    public static function fromName(
        string $name,
        int $maxLength = 60,
        ?string $table = null,
        string $column = 'code',
        string $separator = '-',
        bool $uppercase = true,
    ): string {
        $slug = Str::slug($name, $separator);
        if ($slug === '') {
            $slug = 'code';
        }

        $formatted = $uppercase ? Str::upper($slug) : Str::lower($slug);
        $baseMax = max(1, $maxLength - 6);
        $base = rtrim(Str::limit($formatted, $baseMax, ''), $separator);
        if ($base === '') {
            $base = $uppercase ? 'CODE' : 'code';
        }

        $code = $base;
        if ($table === null) {
            return $code;
        }

        $suffix = 2;
        while (DB::table($table)->where($column, $code)->exists()) {
            $suffixStr = $separator.$suffix;
            $trimmedBase = rtrim(Str::limit($base, max(1, $maxLength - strlen($suffixStr)), ''), $separator);
            $code = $trimmedBase.$suffixStr;
            $suffix++;
        }

        return $code;
    }
}
