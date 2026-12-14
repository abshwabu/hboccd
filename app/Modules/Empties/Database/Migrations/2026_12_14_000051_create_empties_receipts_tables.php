<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('empties_receipts', function (Blueprint $table): void {
            $table->id();
            $table->string('receipt_no', 32)->unique();
            $table->foreignId('branch_id')->constrained('branches');
            $table->timestamp('received_at');
            $table->string('party_type', 24); // customer | bottler | van
            $table->unsignedBigInteger('party_id')->nullable();
            $table->string('reference_type', 32); // van_settlement | customer_depot | from_bottler | to_bottler
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->foreignId('route_id')->nullable()->constrained('routes');
            $table->string('vehicle_plate', 40)->nullable();
            $table->foreignId('clerk_id')->constrained('users');
            $table->string('status', 24)->default('draft'); // draft | counted | posted
            $table->boolean('sort_completed')->default(false);
            $table->decimal('total_credit_etb', 18, 2)->default('0.00');
            $table->json('balance_before')->nullable();
            $table->json('balance_after')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'status']);
            $table->index(['branch_id', 'party_type', 'party_id']);
        });

        Schema::create('empties_receipt_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('empties_receipt_id')->constrained('empties_receipts')->cascadeOnDelete();
            $table->foreignId('returnable_item_id')->nullable()->constrained('returnable_items')->restrictOnDelete();
            $table->foreignId('empty_case_product_id')->nullable()->constrained('products')->restrictOnDelete();
            $table->unsignedInteger('qty_counted_at_source')->default(0);
            $table->unsignedInteger('qty_recounted_at_warehouse')->nullable();
            $table->integer('count_difference')->default(0);
            $table->unsignedInteger('qty_good')->default(0);
            $table->unsignedInteger('qty_damaged')->default(0);
            $table->unsignedInteger('qty_foreign')->default(0);
            $table->unsignedInteger('qty_broken')->default(0);
            $table->decimal('deposit_per_unit', 18, 2)->default('0.00');
            $table->decimal('line_value', 18, 2)->default('0.00');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['empties_receipt_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('empties_receipt_lines');
        Schema::dropIfExists('empties_receipts');
    }
};
