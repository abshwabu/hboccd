<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kpi_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->string('metric', 64);
            $table->string('period', 16); // e.g. YYYY-MM
            $table->decimal('value', 10, 4);
            $table->decimal('target', 10, 4)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'metric', 'period'], 'kpi_snapshots_branch_metric_period_unique');
            $table->index(['branch_id', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kpi_snapshots');
    }
};
