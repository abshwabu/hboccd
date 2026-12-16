<?php

use App\Models\User;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Documents\Contracts\DocumentPrinterContract;
use App\Modules\Documents\Models\PrintLog;
use App\Modules\Documents\Services\DocumentTemplateCatalog;
use App\Support\Contracts\Printable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([BranchSeeder::class, RolesAndPermissionsSeeder::class]);
});

test('1. all 12 document groups render without error and contain at least 5 required fields including document number and branch', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    $user = User::factory()->create(['name' => 'Branch Clerk']);

    /** @var DocumentPrinterContract $printer */
    $printer = app(DocumentPrinterContract::class);

    $twelveGroups = [
        'purchase_order' => ['PO-SHA-2026-0001', 'Supplier:', 'Prepared By', 'Checked By', 'Approved By'],
        'goods_receipt_note' => ['GRN-SHA-2026-0001', 'Driver', 'Storekeeper', 'Supervisor', 'Gate Officer'],
        'gate_pass' => ['GP-SHA-2026-0001', 'Release Status:', 'Storekeeper', 'Gate Officer', 'Driver / Collector'],
        'supplier_claim' => ['CLM-SHA-2026-0001', 'Supplier:', 'Claim Amount:', 'Prepared By', 'Branch Manager'],
        'empties_receipt' => ['EMP-SHA-2026-0001', 'Received From:', 'Balance After:', 'Empties Clerk', 'Supervisor'],
        'stock_count_sheet' => ['CNT-SHA-2026-0001', 'BLIND STOCK COUNT SHEET', 'Physical Cases', 'Counter 1', 'Count Supervisor'],
        'dispatch_sheet' => ['DSP-SHA-2026-0001', 'Seal Number:', 'Joint-Count Verification:', 'Storekeeper (Joint Count)', 'Gate Officer'],
        'customer_invoice' => ['INV-SHA-2026-0001', 'FS Number:', '1. Full Goods', 'Empties Still Owed:', 'Net Payable:'],
        'stock_transfer' => ['TRF-SHA-2026-0001', 'Transfer Type:', 'Dispatched By', 'Received By', 'Supervisor'],
        'van_settlement' => ['SET-SHA-2026-0001', 'Salesman', 'Storekeeper', 'Cashier', 'Supervisor'],
        'depot_day_closing' => ['CLS-SHA-2026-0001', 'Depot End-of-Day Closing Checklist', 'Cashier', 'Branch Manager', 'Finance Reviewer'],
        'payslip' => ['PAY-SHA-2026-0001', 'Employee:', 'Gross Pay:', 'Net Pay:', 'HR / Payroll Officer'],
    ];

    $catalog = DocumentTemplateCatalog::all();
    $id = 500;

    foreach ($twelveGroups as $key => $expectedStrings) {
        $id++;
        $doc = new class extends Model implements Printable
        {
            public string $docKey = '';

            public string $docNo = '';

            public string $tpl = '';

            public function getMorphClass(): string
            {
                return 'Acceptance\\'.$this->docKey;
            }

            public function toPrintData(): array
            {
                return [
                    'title' => ucwords(str_replace('_', ' ', $this->docKey)),
                    'document_no' => $this->docNo,
                    'date' => '2026-06-20',
                ];
            }

            public function printTemplate(): string
            {
                return $this->tpl;
            }
        };
        $doc->setAttribute('id', $id);
        $doc->setAttribute('branch_id', $sha->id);
        $doc->docKey = $key;
        $doc->docNo = $expectedStrings[0];
        $doc->tpl = $catalog[$key]['view'];

        $rendered = $printer->renderPdf($doc, $user, $catalog[$key]['orientation']);
        expect(str_starts_with($rendered['pdf'], '%PDF-'))->toBeTrue();
        expect($rendered['html'])->toContain('Shashemene Branch');

        foreach ($expectedStrings as $needle) {
            expect($rendered['html'])->toContain($needle);
        }

        if ($key === 'stock_count_sheet') {
            expect($rendered['html'])->not->toContain('System Qty');
        }
    }
});

test('2. posted invoice reprints identically except COPY watermark and print count, and QR resolves to permission-checked route', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();

    $owner = User::factory()->create(['name' => 'Owner User']);
    $ownerRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');
    DB::table('role_assignments')->insert([
        'user_id' => $owner->id,
        'role_id' => $ownerRoleId,
        'branch_id' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $unprivileged = User::factory()->create(['name' => 'No Role User']);

    $invoice = new class extends Model implements Printable
    {
        public string $netDue = '4500.00';

        public function getMorphClass(): string
        {
            return 'App\\Modules\\Sales\\Models\\SalesInvoice';
        }

        public function toPrintData(): array
        {
            return [
                'title' => 'Customer Invoice',
                'document_no' => 'INV-SHA-2026-9999',
                'date' => '2026-06-20',
                'net_due' => $this->netDue,
            ];
        }

        public function printTemplate(): string
        {
            return 'documents::templates.customer-invoice';
        }
    };
    $invoice->setAttribute('id', 9999);
    $invoice->setAttribute('branch_id', $sha->id);

    /** @var DocumentPrinterContract $printer */
    $printer = app(DocumentPrinterContract::class);

    $p1 = $printer->renderPdf($invoice, $owner);
    expect($p1['copy_number'])->toBe(1);
    expect($p1['is_copy'])->toBeFalse();
    expect($p1['html'])->toContain('ETB 4500.00')->not->toContain('<div class="watermark">COPY</div>');

    // Mutate in-memory value; reprint must remain frozen at 4500.00 with COPY watermark & copy_number = 2
    $invoice->netDue = '9999.00';
    $p2 = $printer->renderPdf($invoice, $owner);
    expect($p2['copy_number'])->toBe(2);
    expect($p2['is_copy'])->toBeTrue();
    expect($p2['html'])->toContain('ETB 4500.00')->not->toContain('ETB 9999.00')->toContain('<div class="watermark">COPY</div>');
    expect(PrintLog::query()->where('document_id', 9999)->count())->toBe(2);

    // QR deep-link route: unauthenticated 401, unprivileged 403, authorized 200 with print_count = 2
    $this->getJson('/admin/documents/sales-invoice/9999')->assertUnauthorized();
    $this->actingAs($unprivileged)->get('/admin/documents/sales-invoice/9999')->assertForbidden();
    $this->actingAs($owner)
        ->getJson('/admin/documents/sales-invoice/9999')
        ->assertOk()
        ->assertJsonPath('document_id', 9999)
        ->assertJsonPath('print_count', 2);
});
