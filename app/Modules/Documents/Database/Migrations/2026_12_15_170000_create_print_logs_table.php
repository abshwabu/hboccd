<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('print_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('document_type', 160);
            $table->unsignedBigInteger('document_id');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('printed_at');
            $table->unsignedInteger('copy_number')->default(1);
            $table->json('frozen_payload')->nullable();
            $table->timestamps();

            $table->index(['document_type', 'document_id', 'copy_number'], 'print_logs_doc_copy_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('print_logs');
    }
};
