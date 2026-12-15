<?php

namespace App\Modules\Documents\Contracts;

use App\Models\User;
use App\Support\Contracts\Printable;
use Illuminate\Database\Eloquent\Model;

interface DocumentPrinterContract
{
    /**
     * Render a Printable Eloquent document to PDF, record a PrintLog, and return PDF bytes + metadata.
     *
     * @param  Model&Printable  $document
     * @return array{pdf: string, html: string, copy_number: int, is_copy: bool, filename: string, print_log_id: int}
     */
    public function renderPdf(Model $document, User $actor, string $orientation = 'portrait'): array;

    /**
     * Return total print count for a document.
     */
    public function printCount(Model $document): int;
}
