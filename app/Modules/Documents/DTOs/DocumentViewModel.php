<?php

namespace App\Modules\Documents\DTOs;

/**
 * Standard view-model DTO returned by owner modules' Printable::toPrintData() for Module 17 templates.
 */
final readonly class DocumentViewModel
{
    /**
     * @param  array<string, mixed>  $header
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, string>  $totals
     * @param  list<array<string, mixed>>  $empties
     * @param  list<array<string, mixed>>  $checklist
     * @param  list<array<string, mixed>>  $variances
     * @param  list<array{role: string, name?: string, date?: string}>  $signatures
     * @param  array<string, mixed>  $extra
     */
    public function __construct(
        public string $title,
        public string $documentNo,
        public string $date,
        public array $header = [],
        public array $lines = [],
        public array $totals = [],
        public array $empties = [],
        public array $checklist = [],
        public array $variances = [],
        public array $signatures = [],
        public array $extra = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_merge($this->extra, [
            'title' => $this->title,
            'document_no' => $this->documentNo,
            'date' => $this->date,
            'header' => $this->header,
            'lines' => $this->lines,
            'totals' => $this->totals,
            'empties' => $this->empties,
            'checklist' => $this->checklist,
            'variances' => $this->variances,
            'signatures' => $this->signatures,
        ]);
    }
}
