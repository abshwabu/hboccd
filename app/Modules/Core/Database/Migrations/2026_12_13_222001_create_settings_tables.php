<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('setting_definitions', function (Blueprint $table): void {
            $table->string('key', 120)->primary();
            $table->string('group', 64)->index();
            $table->string('label', 160);
            $table->string('type', 32);
            $table->json('default')->nullable();
            $table->json('validation_rules')->nullable();
            $table->boolean('is_branch_scoped')->default(true);
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 120);
            $table->foreignId('branch_id')->nullable()->constrained('branches')->cascadeOnDelete();
            $table->json('value')->nullable();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->foreign('key')
                ->references('key')
                ->on('setting_definitions')
                ->cascadeOnDelete();

            $table->index(['key', 'branch_id', 'effective_from', 'effective_to'], 'settings_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('setting_definitions');
    }
};
