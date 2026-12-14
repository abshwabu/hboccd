<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Contracts\SettingsContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Parties\Database\Seeders\PartiesReferenceSeeder;
use App\Modules\Purchasing\Contracts\SupplierInvoiceServiceContract;
use App\Modules\Purchasing\Filament\Resources\SupplierInvoiceResource;
use App\Modules\Purchasing\Models\SupplierInvoice;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        DocumentSequenceSeeder::class,
        RolesAndPermissionsSeeder::class,
        SettingsSeeder::class,
        CatalogDemoSeeder::class,
        PartiesReferenceSeeder::class,
    ]);
});

it('registers a bottler invoice, computes exact A-I totals via Module 02 calculator, and blocks approval until variance above tolerance is acknowledged', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $financeRoleId = (int) DB::table('roles')->where('name', 'Finance/Accountant')->value('id');
    $finance = User::factory()->create();
    DB::table('role_assignments')->insert([
        'user_id' => $finance->id,
        'role_id' => $financeRoleId,
        'branch_id' => $shaId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // Set price difference tolerance to 0.01 ETB
    app(SettingsContract::class)->set('tolerance_price_difference', '0.01', $shaId, '2026-01-01', $finance->id);

    $supplierId = (int) DB::table('suppliers')->where('code', 'EABSC')->value('id');
    $cokeId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $fantaId = (int) DB::table('products')->where('code', 'FANTA-300-CR-24RB')->value('id');

    $service = app(SupplierInvoiceServiceContract::class);

    // Exact real-world bottler invoice: 1,650 Coke (716,817.44) + 450 Fanta (195,495.67)
    // Line diff = 0.03 > tolerance 0.01 -> requires Finance acknowledgement before approval!
    $invoice = $service->register([
        'branch_id' => $shaId,
        'supplier_id' => $supplierId,
        'invoice_date' => '2026-06-01',
        'supplier_invoice_no' => 'EABSC-2026-00991',
        'delivery_note_no' => 'DN-991',
        'load_number' => 'LOAD-991',
        'withholding_invoice_no' => 'WHT-991',
        'payment_method' => 'bank',
        'bank_refs' => ['bank' => 'CBO', 'tx_no' => 'TX-889900'],
    ], [
        ['product_id' => $cokeId, 'qty_cases' => 1650, 'bottler_line_total' => '716817.44'],
        ['product_id' => $fantaId, 'qty_cases' => 450, 'bottler_line_total' => '195495.67'],
    ], $finance);

    expect($invoice->invoice_no)->toStartWith('SHA-BI-')
        ->and($invoice->total_a)->toBe('912313.11')
        ->and($invoice->total_b)->toBe('228078.28')
        ->and($invoice->total_c)->toBe('0.00')
        ->and($invoice->total_d)->toBe('147000.00')
        ->and($invoice->total_e)->toBe('1287391.39')
        ->and($invoice->total_f)->toBe('193108.71')
        ->and($invoice->total_g)->toBe('1480500.10')
        ->and($invoice->total_h)->toBe('31779.39')
        ->and($invoice->total_i)->toBe('1448720.71')
        ->and($invoice->max_difference_amount)->toBe('0.03')
        ->and($invoice->requires_difference_ack)->toBeTrue()
        ->and($invoice->hasUnacknowledgedDifference())->toBeTrue();

    // Approval blocked until Finance acknowledges the 0.03 rounding difference
    expect(fn () => $service->approve($invoice, $finance))->toThrow(DomainException::class);

    $invoice = $service->acknowledgeDifference($invoice, 'Bottler 4-decimal line rounding variance verified on fiscal invoice', $finance);
    expect($invoice->hasUnacknowledgedDifference())->toBeFalse();

    $invoice = $service->approve($invoice, $finance);
    expect($invoice->status)->toBe(SupplierInvoice::STATUS_APPROVED);

    // Filament resource discovered & renders
    expect(Filament::getPanel('admin')->getResources())->toContain(SupplierInvoiceResource::class);
    $this->actingAs($finance)->withSession(['core.branch_id' => $shaId])
        ->get('/admin/supplier-invoices')
        ->assertOk()
        ->assertSee('EABSC-2026-00991')
        ->assertSee('1448720.71');
});
