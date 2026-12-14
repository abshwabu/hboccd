<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('putaway_tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('goods_receipt_id')->constrained('goods_receipts')->cascadeOnDelete();
            $table->foreignId('goods_receipt_line_id')->unique()->constrained('goods_receipt_lines')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products');
            $table->foreignId('batch_id')->constrained('batches');
            $table->foreignId('from_location_id')->constrained('locations');
            $table->foreignId('suggested_location_id')->constrained('locations');
            $table->foreignId('confirmed_location_id')->nullable()->constrained('locations');
            $table->string('override_reason', 255)->nullable();
            $table->unsignedInteger('qty_cases');
            $table->unsignedInteger('qty_units');
            $table->string('status', 24)->default('pending');
            $table->foreignId('operator_id')->nullable()->constrained('users');
            $table->foreignId('confirmed_by')->nullable()->constrained('users');
            $table->timestamp('confirmed_at')->nullable();
            $table->json('pallet_label_data');
            $table->timestamps();

            $table->index(['branch_id', 'status']);
            $table->index(['goods_receipt_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('putaway_tasks');
    }
};
