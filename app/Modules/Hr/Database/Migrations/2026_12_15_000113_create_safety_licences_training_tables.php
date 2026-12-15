<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('licences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('employee_id')->constrained('employees');
            $table->string('type', 24); // forklift | driving | other
            $table->string('number', 80);
            $table->date('issued_on')->nullable();
            $table->date('expires_on');
            $table->string('status', 24)->default('active'); // active | expired | revoked
            $table->timestamps();

            $table->index(['branch_id', 'type', 'expires_on']);
        });

        Schema::create('ppe_issues', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('employee_id')->constrained('employees');
            $table->string('item_name', 120);
            $table->unsignedSmallInteger('qty')->default(1);
            $table->date('issued_on');
            $table->date('next_replacement_on')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('training_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('employee_id')->constrained('employees');
            $table->string('topic', 160);
            $table->date('completed_on');
            $table->date('expires_on')->nullable();
            $table->string('trainer', 120)->nullable();
            $table->boolean('passed')->default(true);
            $table->timestamps();
        });

        Schema::create('fire_drills', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->date('drill_date');
            $table->unsignedSmallInteger('participants_count')->default(0);
            $table->string('conducted_by', 120);
            $table->text('findings')->nullable();
            $table->date('next_due_date');
            $table->timestamps();

            $table->index(['branch_id', 'drill_date']);
        });

        Schema::create('sales_targets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('employee_id')->constrained('employees');
            $table->string('period', 7); // YYYY-MM
            $table->unsignedInteger('target_cases');
            $table->decimal('flat_bonus_on_target', 18, 2)->default(0);
            $table->decimal('bonus_per_extra_case', 18, 2)->default(0);
            $table->timestamps();

            $table->unique(['branch_id', 'employee_id', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_targets');
        Schema::dropIfExists('fire_drills');
        Schema::dropIfExists('training_records');
        Schema::dropIfExists('ppe_issues');
        Schema::dropIfExists('licences');
    }
};
