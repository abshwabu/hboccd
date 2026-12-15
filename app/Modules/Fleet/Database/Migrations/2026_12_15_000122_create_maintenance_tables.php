<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenance_plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('vehicle_id')->constrained('vehicles');
            $table->string('task', 160);
            $table->unsignedInteger('interval_km')->nullable();
            $table->unsignedInteger('interval_days')->nullable();
            $table->unsignedBigInteger('last_done_odometer')->nullable();
            $table->date('last_done_on')->nullable();
            $table->unsignedBigInteger('next_due_km')->nullable();
            $table->date('next_due_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['branch_id', 'vehicle_id', 'is_active']);
        });

        Schema::create('work_orders', function (Blueprint $table): void {
            $table->id();
            $table->string('wo_no', 64)->unique();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('vehicle_id')->constrained('vehicles');
            $table->foreignId('maintenance_plan_id')->nullable()->constrained('maintenance_plans');
            $table->string('type', 24); // preventive | corrective
            $table->text('description');
            $table->foreignId('opened_by')->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->string('status', 24)->default('requested'); // requested | approved | in_progress | done
            $table->string('vendor', 160)->nullable();
            $table->decimal('labour_cost', 18, 2)->default(0);
            $table->decimal('parts_cost', 18, 2)->default(0);
            $table->decimal('total_cost', 18, 2)->default(0);
            $table->decimal('downtime_hours', 8, 2)->default(0);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'vehicle_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_orders');
        Schema::dropIfExists('maintenance_plans');
    }
};
