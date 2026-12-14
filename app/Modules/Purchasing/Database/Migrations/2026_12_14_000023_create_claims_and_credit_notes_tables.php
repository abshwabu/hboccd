<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('claims', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->string('claim_no', 60)->unique();
            $table->foreignId('supplier_id')->constrained('suppliers');
            $table->foreignId('po_id')->nullable()->constrained('purchase_orders')->nullOnDelete();
            $table->foreignId('supplier_invoice_id')->nullable()->constrained('supplier_invoices')->nullOnDelete();
            $table->unsignedBigInteger('grn_id')->nullable()->index();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->unsignedInteger('qty_cases')->default(0);
            $table->string('claim_type', 20); // shortage | damage | quality | expiry
            $table->json('batch_codes')->nullable();
            $table->decimal('amount', 18, 2)->default('0.00');
            $table->date('delivery_date')->nullable();
            $table->date('deadline')->index();
            $table->string('status', 20)->default('open'); // open | submitted | accepted | rejected | credited
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'status', 'deadline']);
        });

        Schema::create('credit_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('supplier_id')->constrained('suppliers');
            $table->foreignId('claim_id')->nullable()->constrained('claims')->nullOnDelete();
            $table->string('credit_note_no', 100);
            $table->date('credit_date');
            $table->decimal('amount', 18, 2);
            $table->foreignId('applied_to_invoice_id')->nullable()->constrained('supplier_invoices')->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'supplier_id', 'credit_note_no'], 'credit_notes_unique_no');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_notes');
        Schema::dropIfExists('claims');
    }
};
