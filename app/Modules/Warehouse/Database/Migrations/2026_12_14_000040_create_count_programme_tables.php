<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('count_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->string('count_no', 32)->unique();
            $table->string('type', 24); // spot | weekly_section | monthly_full | cycle | surprise
            $table->date('planned_date');
            $table->foreignId('zone_id')->nullable()->constrained('zones');
            $table->foreignId('witness_user_id')->nullable()->constrained('users');
            $table->string('status', 24)->default('planned'); // planned | counting | system_entered | reviewing | closed
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'type', 'planned_date']);
            $table->index(['branch_id', 'status']);
        });

        Schema::create('count_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('session_id')->constrained('count_sessions')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products');
            $table->foreignId('batch_id')->nullable()->constrained('batches');
            $table->foreignId('location_id')->nullable()->constrained('locations');
            $table->unsignedInteger('count1_cases')->nullable();
            $table->unsignedInteger('count1_loose')->nullable();
            $table->unsignedInteger('recount_cases')->nullable();
            $table->unsignedInteger('recount_loose')->nullable();
            $table->foreignId('counter_id')->nullable()->constrained('users');
            $table->foreignId('recounter_id')->nullable()->constrained('users');
            $table->bigInteger('system_units')->nullable();
            $table->bigInteger('variance_units')->nullable();
            $table->string('reason_code', 4)->nullable(); // A to G
            $table->text('notes')->nullable();
            $table->uuid('client_uuid')->nullable()->unique();
            $table->timestamps();

            $table->index(['session_id', 'product_id']);
            $table->index(['session_id', 'location_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('count_lines');
        Schema::dropIfExists('count_sessions');
    }
};
