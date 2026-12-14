<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('replenishment_flags', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('product_id')->constrained('products');
            $table->boolean('is_urgent')->default(false);
            $table->unsignedInteger('urgent_cases')->default(0);
            $table->string('note', 255)->nullable();
            $table->foreignId('flagged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['branch_id', 'product_id']);
        });

        Schema::create('purchase_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->string('po_no', 60)->unique();
            $table->foreignId('supplier_id')->constrained('suppliers');
            $table->foreignId('plant_id')->nullable()->constrained('supplier_plants')->nullOnDelete();
            $table->string('status', 30)->default('draft'); // draft | checked | approved | sent | confirmed | partially_received | received | closed | cancelled
            $table->date('expected_date')->nullable();
            $table->string('bottler_order_ref', 100)->nullable();
            $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('checked_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'status']);
        });

        Schema::create('purchase_order_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products');
            $table->unsignedInteger('qty_cases');
            $table->unsignedInteger('confirmed_cases')->nullable();
            $table->unsignedInteger('received_cases')->default(0);
            $table->decimal('unit_price', 18, 4)->nullable();
            $table->decimal('service_charge_per_case', 18, 2)->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_order_lines');
        Schema::dropIfExists('purchase_orders');
        Schema::dropIfExists('replenishment_flags');
    }
};
