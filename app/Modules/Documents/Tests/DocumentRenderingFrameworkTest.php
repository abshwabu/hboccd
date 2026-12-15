<?php

use App\Models\User;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Documents\Contracts\DocumentPrinterContract;
use App\Modules\Documents\Models\PrintLog;
use App\Support\Contracts\Printable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([BranchSeeder::class]);
});

test('document printer renders A4 PDF with QR, reusable components, print_logs, COPY watermark on reprint, and frozen payload', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    $user = User::factory()->create(['name' => 'Alemayehu T.']);

    $doc = new class extends Model implements Printable
    {
        public string $dynamicNote = 'ORIGINAL-DATA-1000.00';

        public function getMorphClass(): string
        {
            return 'App\\Modules\\Sales\\Models\\SalesInvoice';
        }

        public function toPrintData(): array
        {
            return [
                'title' => 'Customer Sales Invoice',
                'document_no' => 'INV-SHA-2026-0001',
                'date' => '2026-06-15',
                'lines' => [
                    ['description' => 'Coca-Cola 300ml (24)', 'qty' => 10, 'unit_price' => '100.00', 'total' => $this->dynamicNote],
                ],
                'totals' => ['Net Due' => '1000.00'],
                'empties' => [
                    ['item' => 'RGB Crate 24', 'condition' => 'good', 'cases' => 10, 'deposit_etb' => '2000.00'],
                ],
                'checklist' => [
                    ['label' => 'Brakes OK', 'passed' => true, 'note' => 'Checked'],
                ],
                'variances' => [
                    ['label' => 'Cash', 'expected' => '1000.00', 'actual' => '1000.00', 'variance' => '0.00'],
                ],
                'photos' => [
                    ['label' => 'Receipt Photo', 'path' => 'attachments/receipt.jpg'],
                ],
                'signatures' => [
                    ['role' => 'Prepared By', 'name' => 'Alemayehu T.', 'date' => '2026-06-15'],
                    ['role' => 'Approved By', 'name' => 'Manager', 'date' => '2026-06-15'],
                ],
            ];
        }

        public function printTemplate(): string
        {
            return 'documents::generic';
        }
    };
    $doc->setAttribute('id', 42);
    $doc->setAttribute('branch_id', $sha->id);

    /** @var DocumentPrinterContract $printer */
    $printer = app(DocumentPrinterContract::class);

    // 1st print: original, no COPY watermark, valid PDF bytes
    $first = $printer->renderPdf($doc, $user, 'portrait');
    expect($first['copy_number'])->toBe(1);
    expect($first['is_copy'])->toBeFalse();
    expect(str_starts_with($first['pdf'], '%PDF-'))->toBeTrue();
    expect($first['html'])->toContain('Haji Buno OCCD');
    expect($first['html'])->toContain('Shashemene Branch');
    expect($first['html'])->toContain('INV-SHA-2026-0001');
    expect($first['html'])->toContain('data:image/svg+xml;base64,');
    expect($first['html'])->toContain('ORIGINAL-DATA-1000.00');
    expect($first['html'])->not->toContain('<div class="watermark">COPY</div>');

    // Mutate underlying document; reprint MUST still render frozen data + visible COPY watermark
    $doc->dynamicNote = 'MUTATED-DATA-9999.99';
    $second = $printer->renderPdf($doc, $user, 'landscape');
    expect($second['copy_number'])->toBe(2);
    expect($second['is_copy'])->toBeTrue();
    expect(str_starts_with($second['pdf'], '%PDF-'))->toBeTrue();
    expect($second['html'])->toContain('<div class="watermark">COPY</div>');
    expect($second['html'])->toContain('ORIGINAL-DATA-1000.00');
    expect($second['html'])->not->toContain('MUTATED-DATA-9999.99');

    expect($printer->printCount($doc))->toBe(2);
    expect(PrintLog::query()->count())->toBe(2);
});
