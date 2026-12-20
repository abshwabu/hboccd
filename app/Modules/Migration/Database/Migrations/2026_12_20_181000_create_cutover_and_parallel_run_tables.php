<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cutover_signoffs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->date('cutover_date');
            $table->string('status', 20)->default('open'); // open | frozen | signed_off | live
            $table->foreignId('gm_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('gm_signed_at')->nullable();
            $table->foreignId('finance_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finance_signed_at')->nullable();
            $table->foreignId('warehouse_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('warehouse_signed_at')->nullable();
            $table->foreignId('sales_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sales_signed_at')->nullable();
            $table->timestamp('frozen_at')->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'cutover_date'], 'cutover_signoffs_branch_date_unique');
        });

        Schema::create('parallel_run_reconciliations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->date('run_date');
            $table->bigInteger('paper_stock_cases')->default(0);
            $table->bigInteger('system_stock_cases')->default(0);
            $table->bigInteger('stock_diff_cases')->default(0);
            $table->decimal('paper_cash_etb', 18, 2)->default('0.00');
            $table->decimal('system_cash_etb', 18, 2)->default('0.00');
            $table->decimal('cash_diff_etb', 18, 2)->default('0.00');
            $table->bigInteger('paper_empties_cases')->default(0);
            $table->bigInteger('system_empties_cases')->default(0);
            $table->bigInteger('empties_diff_cases')->default(0);
            $table->boolean('is_matched')->default(false);
            $table->foreignId('recorded_by')->constrained('users');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'run_date'], 'parallel_run_branch_date_unique');
        });

        Schema::create('downtime_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->string('document_type', 80);
            $table->string('original_number', 80);
            $table->date('original_date');
            $table->timestamp('entered_at');
            $table->boolean('within_24h')->default(true);
            $table->text('reason');
            $table->foreignId('entered_by')->constrained('users');
            $table->timestamps();

            $table->index(['branch_id', 'document_type', 'original_date'], 'downtime_entries_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('downtime_entries');
        Schema::dropIfExists('parallel_run_reconciliations');
        Schema::dropIfExists('cutover_signoffs');
    }
};
