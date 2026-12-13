<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->cascadeOnDelete();
            $table->string('attachable_type', 160);
            $table->unsignedBigInteger('attachable_id');
            $table->string('disk', 32)->default('local');
            $table->string('path', 500);
            $table->string('thumbnail_path', 500)->nullable();
            $table->string('original_name', 255);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size_bytes');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->index(['attachable_type', 'attachable_id'], 'attachments_morph_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attachments');
    }
};
