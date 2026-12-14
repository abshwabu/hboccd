<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_invoices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->string('invoice_no', 60)->unique();
            $table->foreignId('supplier_id')->constrained('suppliers');
            $table->foreignId('po_id')->nullable()->constrained('purchase_orders')->nullOnDelete();
            $table->date('invoice_date');
            $table->string('supplier_invoice_no', 100);
            $table->string('delivery_note_no', 100)->nullable();
            $table->string('load_number', 80)->nullable();
            $table->string('withholding_invoice_no', 100)->nullable();
            $table->string('payment_method', 30)->default('bank');
            $table->json('bank_refs')->nullable();
            $table->string('status', 20)->default('registered'); // registered | matched | approved | paid

            // System-computed totals A..I (I = payable = G - H)
            $table->decimal('total_a', 18, 2)->default('0.00');
            $table->decimal('total_b', 18, 2)->default('0.00');
            $table->decimal('total_c', 18, 2)->default('0.00');
            $table->decimal('total_d', 18, 2)->default('0.00');
            $table->decimal('total_e', 18, 2)->default('0.00');
            $table->decimal('total_f', 18, 2)->default('0.00');
            $table->decimal('total_g', 18, 2)->default('0.00');
            $table->decimal('total_h', 18, 2)->default('0.00');
            $table->decimal('total_i', 18, 2)->default('0.00');

            // Bottler-typed totals and tolerance variance tracking
            $table->json('bottler_totals')->nullable();
            $table->json('computed_differences')->nullable();
            $table->decimal('max_difference_amount', 18, 2)->default('0.00');
            $table->boolean('requires_difference_ack')->default(false);
            $table->foreignId('difference_acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('difference_acknowledged_at')->nullable();
            $table->text('difference_ack_reason')->nullable();

            $table->foreignId('registered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'supplier_id', 'supplier_invoice_no'], 'supplier_inv_unique_no');
            $table->index(['branch_id', 'status']);
        });

        Schema::create('supplier_invoice_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('supplier_invoice_id')->constrained('supplier_invoices')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products');
            $table->unsignedInteger('qty_cases');
            $table->decimal('unit_price', 18, 4)->nullable();
            $table->decimal('service_charge_per_case', 18, 2)->nullable();
            $table->decimal('bottler_line_total', 18, 2)->nullable();
            $table->decimal('recomputed_line_total', 18, 2)->default('0.00');
            $table->decimal('line_total', 18, 2)->default('0.00');
            $table->decimal('line_total_difference', 18, 2)->default('0.00');
            $table->decimal('excise_amount', 18, 2)->default('0.00');
            $table->decimal('service_charge_amount', 18, 2)->default('0.00');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_invoice_lines');
        Schema::dropIfExists('supplier_invoices');
    }
};
