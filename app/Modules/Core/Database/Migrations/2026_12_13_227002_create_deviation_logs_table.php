<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deviation_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->string('process', 80);
            $table->text('reason');
            $table->string('status', 24)->default('pending');
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('document_type', 160);
            $table->unsignedBigInteger('document_id');
            $table->timestamps();

            $table->index(['branch_id', 'process', 'status'], 'deviation_logs_lookup_idx');
            $table->index(['document_type', 'document_id'], 'deviation_logs_morph_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deviation_logs');
    }
};
