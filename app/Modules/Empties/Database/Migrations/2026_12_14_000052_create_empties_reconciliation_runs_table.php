<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('empties_reconciliation_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->string('run_no', 50);
            $table->date('period_start');
            $table->date('period_end');
            $table->bigInteger('opening_balance')->default(0);
            $table->bigInteger('bought_qty')->default(0);
            $table->bigInteger('delivered_to_customers_qty')->default(0);
            $table->bigInteger('collected_from_customers_and_vans_qty')->default(0);
            $table->bigInteger('returned_to_bottler_qty')->default(0);
            $table->bigInteger('expected_closing_balance')->default(0);
            $table->bigInteger('closing_balance')->default(0);
            $table->bigInteger('variance_qty')->default(0);
            $table->decimal('variance_pct', 8, 4)->default(0);
            $table->decimal('threshold_pct', 8, 4)->default(1);
            $table->boolean('exceeded_threshold')->default(false);
            $table->unsignedBigInteger('investigation_id')->nullable();
            $table->json('breakdown')->nullable();
            $table->foreignId('run_by')->nullable()->constrained('users');
            $table->timestamp('ran_at');
            $table->timestamps();

            $table->unique(['branch_id', 'run_no'], 'empties_recon_branch_run_no_unique');
            $table->index(['branch_id', 'period_start', 'period_end'], 'empties_recon_branch_period_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('empties_reconciliation_runs');
    }
};
