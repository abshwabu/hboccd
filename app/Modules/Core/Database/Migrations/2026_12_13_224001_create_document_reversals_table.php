<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_reversals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->string('document_type', 160);
            $table->unsignedBigInteger('document_id');
            $table->string('reversal_document_type', 160)->nullable();
            $table->unsignedBigInteger('reversal_document_id')->nullable();
            $table->text('reason');
            $table->foreignId('reversed_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reversed_at');
            $table->timestamps();

            $table->unique(['document_type', 'document_id'], 'document_reversals_unique_doc');
            $table->index(['branch_id', 'document_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_reversals');
    }
};
