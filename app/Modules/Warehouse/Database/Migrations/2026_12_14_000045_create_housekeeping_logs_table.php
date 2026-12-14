<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('housekeeping_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->date('log_date');
            $table->foreignId('supervisor_id')->nullable()->constrained('users');
            $table->timestamp('signed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'log_date'], 'housekeeping_logs_branch_date_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('housekeeping_logs');
    }
};
