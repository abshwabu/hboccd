<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_sequences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->string('type', 64);
            $table->string('prefix', 16);
            $table->unsignedBigInteger('next_number')->default(1);
            $table->unsignedTinyInteger('padding')->default(6);
            $table->timestamps();

            $table->unique(['branch_id', 'type']);
        });

        Schema::create('document_numbers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->string('type', 64);
            $table->unsignedBigInteger('sequence_number');
            $table->string('formatted_number', 64)->unique();
            $table->timestamp('issued_at')->useCurrent();

            $table->unique(['branch_id', 'type', 'sequence_number']);
            $table->index(['branch_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_numbers');
        Schema::dropIfExists('document_sequences');
    }
};
