<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fefo_overrides', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('product_id')->constrained('products');
            $table->foreignId('released_batch_id')->constrained('batches');
            $table->foreignId('older_batch_id')->constrained('batches');
            $table->unsignedBigInteger('qty_units');
            $table->foreignId('supervisor_id')->constrained('users');
            $table->string('reason', 255);
            $table->string('document_type', 160)->nullable();
            $table->unsignedBigInteger('document_id')->nullable();
            $table->timestamp('overridden_at');
            $table->timestamps();

            $table->index(['branch_id', 'overridden_at']);
            $table->index(['branch_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fefo_overrides');
    }
};
