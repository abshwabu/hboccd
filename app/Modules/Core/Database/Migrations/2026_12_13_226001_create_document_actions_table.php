<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_actions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->cascadeOnDelete();
            $table->string('chain_key', 120)->index();
            $table->string('document_type', 160);
            $table->unsignedBigInteger('document_id');
            $table->string('action_key', 80)->index();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->json('metadata')->nullable();
            $table->timestamp('performed_at')->useCurrent();

            $table->index(['chain_key', 'action_key'], 'doc_actions_chain_action_idx');
            $table->index(['chain_key', 'user_id'], 'doc_actions_chain_user_idx');
            $table->index(['document_type', 'document_id'], 'doc_actions_morph_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_actions');
    }
};
