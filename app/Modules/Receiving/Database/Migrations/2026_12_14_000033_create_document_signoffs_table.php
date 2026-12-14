<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_signoffs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->morphs('document');
            $table->string('role_label', 40);
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->string('signer_name', 120)->nullable();
            $table->boolean('ticked')->default(true);
            $table->timestamp('signed_at');
            $table->string('method', 32);
            $table->timestamps();

            $table->unique(['document_type', 'document_id', 'role_label'], 'document_signoffs_doc_role_unique');
            $table->index(['branch_id', 'signed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_signoffs');
    }
};
