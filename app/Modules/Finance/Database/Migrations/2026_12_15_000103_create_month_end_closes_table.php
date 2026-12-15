<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('month_end_closes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches');
            $table->foreignId('fiscal_period_id')->constrained('fiscal_periods');
            $table->json('checklist');
            $table->string('status', 24)->default('in_progress'); // in_progress | signed_off
            $table->foreignId('signed_off_by')->nullable()->constrained('users');
            $table->timestamp('signed_off_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'fiscal_period_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('month_end_closes');
    }
};
