<?php

use App\Models\User;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Documents\Contracts\DocumentPrinterContract;
use App\Modules\Documents\Services\DocumentTemplateCatalog;
use App\Support\Contracts\Printable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([BranchSeeder::class]);
});

test('all 26 Procedures Document templates render valid PDFs with required fields and signature blocks', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    $user = User::factory()->create(['name' => 'Test Printer']);

    /** @var DocumentPrinterContract $printer */
    $printer = app(DocumentPrinterContract::class);

    $catalog = DocumentTemplateCatalog::all();
    expect(count($catalog))->toBe(26);

    $id = 100;
    foreach ($catalog as $key => $meta) {
        $id++;
        $viewName = $meta['view'];
        $doc = new class extends Model implements Printable
        {
            public string $docKey = '';

            public string $tpl = '';

            public function getMorphClass(): string
            {
                return 'Doc\\'.$this->docKey;
            }

            public function toPrintData(): array
            {
                return [
                    'title' => ucwords(str_replace('_', ' ', $this->docKey)),
                    'document_no' => strtoupper($this->docKey).'-001',
                    'date' => '2026-06-15',
                    'fs_number' => 'FS-000123',
                    'lines' => [
                        ['code' => 'COKE-300', 'product' => 'Coca-Cola 300ml', 'description' => 'Coca-Cola 300ml', 'qty' => 10, 'unit_price' => '100.00', 'total' => '1000.00'],
                    ],
                    'empties' => [
                        ['item' => 'RGB Crate 24', 'condition' => 'good', 'cases' => 10, 'deposit_etb' => '2000.00'],
                    ],
                    'checklist' => [
                        ['label' => 'Brakes OK', 'passed' => true, 'note' => 'OK'],
                    ],
                    'variances' => [
                        ['label' => 'Cash', 'expected' => '1000.00', 'actual' => '1000.00', 'variance' => '0.00'],
                    ],
                ];
            }

            public function printTemplate(): string
            {
                return $this->tpl;
            }
        };
        $doc->docKey = $key;
        $doc->tpl = $viewName;
        $doc->setAttribute('id', $id);
        $doc->setAttribute('branch_id', $sha->id);

        $rendered = $printer->renderPdf($doc, $user, $meta['orientation']);
        expect(str_starts_with($rendered['pdf'], '%PDF-'))->toBeTrue();

        if ($key === 'stock_count_sheet') {
            expect($rendered['html'])->toContain('BLIND STOCK COUNT SHEET');
            expect($rendered['html'])->not->toContain('System Qty');
        }
        if ($key === 'destruction_certificate') {
            expect($rendered['html'])->toContain('Witness 1')->toContain('Witness 2');
        }
        if ($key === 'goods_receipt_note') {
            expect($rendered['html'])->toContain('Driver')->toContain('Storekeeper')->toContain('Supervisor')->toContain('Gate Officer');
        }
        if ($key === 'van_settlement') {
            expect($rendered['html'])->toContain('Salesman')->toContain('Storekeeper')->toContain('Cashier')->toContain('Supervisor');
        }
        if ($key === 'customer_invoice') {
            expect($rendered['html'])->toContain('FS-000123')->toContain('Empties Still Owed');
        }
    }
});
