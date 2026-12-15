<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dispatch_sheets', function (Blueprint $table): void {
            $table->id();
            $table->string('sheet_no', 40);
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('pick_list_id')->nullable()->constrained('pick_lists');
            $table->string('dispatch_type', 30)->default('delivery'); // van_load | delivery | depot_pickup | stock_transfer
            $table->string('vehicle_id', 40); // plate string until Module 15
            $table->string('driver_or_salesman', 160);
            $table->foreignId('driver_user_id')->nullable()->constrained('users');
            $table->string('route', 120)->nullable();
            $table->json('drops')->nullable();
            $table->string('seal_no', 60)->nullable();
            $table->foreignId('loaded_by')->nullable()->constrained('users');
            $table->foreignId('checker_id')->nullable()->constrained('users');
            $table->json('opening_full_goods')->nullable();
            $table->json('empties_issued')->nullable();
            $table->boolean('space_kept_for_returns')->default(false);
            $table->foreignId('checklist_run_id')->nullable()->constrained('checklist_runs');
            $table->string('status', 20)->default('draft'); // draft | loading | signed_off | dispatched | cancelled
            $table->timestamp('dispatched_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'sheet_no'], 'dispatch_sheets_branch_no_unique');
            $table->index(['branch_id', 'status'], 'dispatch_sheets_branch_status_idx');
            $table->index(['branch_id', 'dispatch_type'], 'dispatch_sheets_branch_type_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dispatch_sheets');
    }
};
