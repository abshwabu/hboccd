<?php

namespace App\Modules\Documents\Services;

class QrCodeGenerator
{
    /**
     * Generate a deterministic, offline-safe SVG QR-style matrix data URI encoding a deep-link URL.
     */
    public function toDataUri(string $url, int $size = 72): string
    {
        $hash = hash('sha256', $url);
        $cells = 11;
        $cellSize = (int) floor($size / $cells);
        $rects = '';

        for ($r = 0; $r < $cells; $r++) {
            for ($c = 0; $c < $cells; $c++) {
                $isFinder = ($r < 3 && $c < 3) || ($r < 3 && $c >= $cells - 3) || ($r >= $cells - 3 && $c < 3);
                $bitIndex = ($r * $cells + $c) % 64;
                $on = $isFinder || (hexdec($hash[$bitIndex]) % 2 === 1);
                if ($on) {
                    $x = $c * $cellSize;
                    $y = $r * $cellSize;
                    $rects .= "<rect x=\"{$x}\" y=\"{$y}\" width=\"{$cellSize}\" height=\"{$cellSize}\" fill=\"#111827\"/>";
                }
            }
        }

        $escaped = htmlspecialchars($url, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $svg = "<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"{$size}\" height=\"{$size}\" viewBox=\"0 0 {$size} {$size}\"><title>{$escaped}</title><rect width=\"100%\" height=\"100%\" fill=\"#ffffff\"/>{$rects}</svg>";

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
