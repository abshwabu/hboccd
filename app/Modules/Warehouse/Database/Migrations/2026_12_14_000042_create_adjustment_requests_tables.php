<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('adjustment_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('request_no', 32)->unique();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('count_session_id')->nullable()->constrained('count_sessions');
            $table->string('status', 24)->default('draft'); // draft | requested | approved | posted | rejected
            $table->string('reason', 120);
            $table->string('independent_recount_ref', 120)->nullable();
            $table->text('explanation')->nullable();
            $table->text('corrective_action')->nullable();
            $table->decimal('total_value', 18, 2)->default('0.00');
            $table->boolean('requires_gm_approval')->default(false);
            $table->foreignId('requested_by')->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('gm_approved_by')->nullable()->constrained('users');
            $table->timestamp('gm_approved_at')->nullable();
            $table->foreignId('posted_by')->nullable()->constrained('users');
            $table->timestamp('posted_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'status']);
        });

        Schema::create('adjustment_request_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('adjustment_request_id')->constrained('adjustment_requests')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products');
            $table->foreignId('batch_id')->constrained('batches');
            $table->foreignId('location_id')->constrained('locations');
            $table->bigInteger('qty_delta_units'); // signed: positive = gain, negative = loss
            $table->decimal('unit_cost', 18, 4)->default('0.0000');
            $table->decimal('line_value', 18, 2)->default('0.00');
            $table->timestamps();

            $table->index(['adjustment_request_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('adjustment_request_lines');
        Schema::dropIfExists('adjustment_requests');
    }
};
