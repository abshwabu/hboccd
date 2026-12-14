<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('investigations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->morphs('source');
            $table->timestamp('due_at');
            $table->foreignId('owner_id')->nullable()->constrained('users');
            $table->string('status', 24)->default('open'); // open | in_progress | resolved | escalated
            $table->text('findings')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('last_reminded_at')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'status']);
            $table->index(['branch_id', 'due_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('investigations');
    }
};
