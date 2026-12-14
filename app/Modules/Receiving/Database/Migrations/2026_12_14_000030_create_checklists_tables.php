<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('checklist_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name', 160);
            $table->text('description')->nullable();
            $table->json('items');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('checklist_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('template_id')->constrained('checklist_templates');
            $table->morphs('subject');
            $table->json('answers');
            $table->boolean('is_complete')->default(false);
            $table->foreignId('completed_by')->nullable()->constrained('users');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['template_id', 'subject_type', 'subject_id'], 'checklist_runs_template_subject_unique');
            $table->index(['branch_id', 'is_complete']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('checklist_runs');
        Schema::dropIfExists('checklist_templates');
    }
};
