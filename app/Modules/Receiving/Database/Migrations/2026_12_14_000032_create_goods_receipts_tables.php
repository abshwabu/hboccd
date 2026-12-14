<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goods_receipts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->string('grn_no', 32)->unique();
            $table->foreignId('po_id')->nullable()->constrained('purchase_orders');
            $table->foreignId('gate_log_id')->constrained('gate_logs');
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers');
            $table->timestamp('received_at');
            $table->string('status', 24)->default('draft');
            $table->foreignId('storekeeper_id')->constrained('users');
            $table->foreignId('supervisor_id')->nullable()->constrained('users');
            $table->boolean('is_unordered')->default(false);
            $table->foreignId('deviation_id')->nullable()->constrained('deviation_logs');
            $table->boolean('requires_supervisor_signoff')->default(false);
            $table->json('empties_received')->nullable();
            $table->json('empties_returned')->nullable();
            $table->json('empties_balance')->nullable();
            $table->timestamp('counted_at')->nullable();
            $table->timestamp('compared_at')->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->uuid('client_uuid')->nullable()->unique();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'status']);
            $table->index(['branch_id', 'po_id']);
            $table->index(['branch_id', 'received_at']);
        });

        Schema::create('goods_receipt_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('goods_receipt_id')->constrained('goods_receipts')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products');
            $table->unsignedInteger('ordered_qty')->default(0);
            $table->unsignedInteger('delivery_note_qty')->default(0);
            $table->unsignedInteger('counted_qty')->nullable();
            $table->unsignedInteger('damaged_qty')->default(0);
            $table->unsignedInteger('accepted_qty')->default(0);
            $table->date('production_date')->nullable();
            $table->date('expiry_date')->nullable();
            $table->string('batch_code', 80)->nullable();
            $table->foreignId('location_id')->nullable()->constrained('locations');
            $table->string('quality_issue', 24)->nullable();
            $table->string('decision', 24)->default('accept');
            $table->boolean('shelf_life_flagged')->default(false);
            $table->integer('remaining_shelf_life_days')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['goods_receipt_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goods_receipt_lines');
        Schema::dropIfExists('goods_receipts');
    }
};
