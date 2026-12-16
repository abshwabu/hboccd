<?php

use App\Models\User;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Documents\Contracts\DocumentPrinterContract;
use App\Support\Contracts\Printable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([BranchSeeder::class]);
});

test('quality snapshot: multi-page large table repeats headers, places totals on last page, and matches source document numbers', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    $user = User::factory()->create(['name' => 'Quality Auditor']);

    $lines = [];
    for ($i = 1; $i <= 80; $i++) {
        $lines[] = [
            'description' => "Coca-Cola SKU Line #{$i}",
            'qty' => 2,
            'unit_price' => '125.00',
            'total' => '250.00',
        ];
    }
    // 80 lines * 250.00 = 20,000.00
    $expectedTotal = '20000.00';

    $doc = new class extends Model implements Printable
    {
        /** @var list<array<string, mixed>> */
        public array $items = [];

        public string $grandTotal = '0.00';

        public function getMorphClass(): string
        {
            return 'Quality\\LargeInvoice';
        }

        public function toPrintData(): array
        {
            return [
                'title' => 'Large Multi-Page Order',
                'document_no' => 'ORD-SHA-2026-0080',
                'date' => '2026-06-20',
                'lines' => $this->items,
                'totals' => ['Grand Total' => $this->grandTotal],
                'signatures' => [
                    ['role' => 'Prepared By', 'name' => 'Clerk A', 'date' => '2026-06-20'],
                    ['role' => 'Approved By', 'name' => 'Manager B', 'date' => '2026-06-20'],
                ],
            ];
        }

        public function printTemplate(): string
        {
            return 'documents::generic';
        }
    };
    $doc->setAttribute('id', 8080);
    $doc->setAttribute('branch_id', $sha->id);
    $doc->items = $lines;
    $doc->grandTotal = $expectedTotal;

    /** @var DocumentPrinterContract $printer */
    $printer = app(DocumentPrinterContract::class);
    $rendered = $printer->renderPdf($doc, $user, 'portrait');

    expect(str_starts_with($rendered['pdf'], '%PDF-'))->toBeTrue();
    // Repeated headers & totals-on-last-page CSS rules present
    expect($rendered['html'])->toContain('display: table-header-group;');
    expect($rendered['html'])->toContain('display: table-row-group;');
    // Required fields, source numbers & signatures present
    expect($rendered['html'])->toContain('ORD-SHA-2026-0080');
    expect($rendered['html'])->toContain('Coca-Cola SKU Line #1');
    expect($rendered['html'])->toContain('Coca-Cola SKU Line #80');
    expect($rendered['html'])->toContain('ETB 20000.00');
    expect($rendered['html'])->toContain('Prepared By')->toContain('Approved By');
    // Multi-page PDF has more than 1 page object
    $pageCount = preg_match_all('/\/Type\s*\/Page\b/', $rendered['pdf']);
    expect($pageCount)->toBeGreaterThan(1);
});
