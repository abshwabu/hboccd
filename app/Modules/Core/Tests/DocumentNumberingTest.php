<?php

use App\Models\User;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Exceptions\ConsolidatedModeWriteException;
use App\Modules\Core\Filament\Pages\DocumentGapReport;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\DocumentSequence;
use App\Modules\Core\Services\AccessService;
use App\Modules\Core\Services\BranchContext;
use App\Modules\Core\Services\DocumentGapDetector;
use App\Modules\Core\Services\DocumentNumber;
use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        RolesAndPermissionsSeeder::class,
        DocumentSequenceSeeder::class,
    ]);
});

it('generates branch-prefixed sequential document numbers using row locks and blocks consolidated mode', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    $kof = Branch::query()->where('code', 'KOF')->firstOrFail();

    DocumentSequence::query()
        ->where('branch_id', $sha->id)
        ->where('type', 'purchase_order')
        ->update(['next_number' => 123]);

    expect(DocumentNumber::next('purchase_order', $sha->id))->toBe('SHA-PO-000123')
        ->and(DocumentNumber::next('purchase_order', $sha->id))->toBe('SHA-PO-000124')
        ->and(DocumentNumber::next('purchase_order', $kof->id))->toBe('KOF-PO-000001');

    // Uses active BranchContext when branchId is omitted
    $context = app(BranchContext::class);
    $context->setBranch($kof->id);
    expect(DocumentNumber::next('sales_invoice'))->toBe('KOF-INV-000001');

    // Consolidated mode blocks issuing new document numbers
    $context->setConsolidated();
    expect(fn (): string => DocumentNumber::next('purchase_order', $sha->id))
        ->toThrow(ConsolidatedModeWriteException::class);
});

it('detects missing numbers in document_numbers and registered module tables via command and report', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();

    DocumentNumber::next('purchase_order', $sha->id); // 1
    DocumentNumber::next('purchase_order', $sha->id); // 2
    DocumentNumber::next('purchase_order', $sha->id); // 3
    DocumentNumber::next('purchase_order', $sha->id); // 4

    // Simulate a missing #2 in the ledger
    DB::table('document_numbers')
        ->where('branch_id', $sha->id)
        ->where('type', 'purchase_order')
        ->where('sequence_number', 2)
        ->delete();

    $detector = app(DocumentGapDetector::class);
    $gaps = $detector->detect('purchase_order', $sha->id);

    expect($gaps)->toHaveCount(1)
        ->and($gaps[0]['missing_count'])->toBe(1)
        ->and($gaps[0]['missing_numbers'])->toBe(['SHA-PO-000002']);

    $this->artisan('core:document-gaps', ['--branch' => 'SHA', '--type' => 'purchase_order'])
        ->expectsOutputToContain('SHA-PO-000002')
        ->assertSuccessful();

    // Also supports registered transactional tables
    Schema::create('test_sales_invoices', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('branch_id');
        $table->string('document_no');
    });

    try {
        $n1 = DocumentNumber::next('sales_invoice', $sha->id);
        DocumentNumber::next('sales_invoice', $sha->id); // skipped in table
        $n3 = DocumentNumber::next('sales_invoice', $sha->id);

        DB::table('test_sales_invoices')->insert([
            ['branch_id' => $sha->id, 'document_no' => $n1],
            ['branch_id' => $sha->id, 'document_no' => $n3],
        ]);

        $detector->registerSource('sales_invoice', 'test_sales_invoices', 'document_no');
        $invoiceGaps = $detector->detect('sales_invoice', $sha->id);

        expect($invoiceGaps[0]['missing_numbers'])->toBe(['SHA-INV-000002']);
    } finally {
        Schema::dropIfExists('test_sales_invoices');
    }
});

it('exposes the Document Number Gap Report in Filament under Reports', function (): void {
    $panel = Filament::getPanel('admin');
    expect($panel->getPages())->toContain(DocumentGapReport::class);

    $owner = User::factory()->create();
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();

    app(AccessService::class)->assignRole($owner, 'Owner/General Manager', null);

    DocumentNumber::next('purchase_order', $sha->id);
    DocumentNumber::next('purchase_order', $sha->id);
    DB::table('document_numbers')
        ->where('branch_id', $sha->id)
        ->where('type', 'purchase_order')
        ->where('sequence_number', 1)
        ->delete();

    $this->actingAs($owner)
        ->get('/admin/document-gap-report')
        ->assertOk()
        ->assertSee('Document Number Gap Report')
        ->assertSee('SHA-PO-000001');
});
