<?php

namespace App\Support\Contracts;

interface Printable
{
    /**
     * Return structured data passed to the document print template.
     *
     * @return array<string, mixed>
     */
    public function toPrintData(): array;

    /**
     * Return the Blade view template name for rendering this printable document.
     */
    public function printTemplate(): string;
}
