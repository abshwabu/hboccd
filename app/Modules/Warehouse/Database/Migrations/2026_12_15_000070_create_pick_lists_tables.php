<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pick_lists', function (Blueprint $table): void {
            $table->id();
            $table->string('pick_no', 40);
            $table->foreignId('branch_id')->constrained('branches');
            $table->string('source_type', 40); // sales_order | van_load | stock_transfer
            $table->unsignedBigInteger('source_id');
            $table->string('truck_route_ref', 100)->nullable();
            $table->string('status', 20)->default('created'); // created | picking | picked | verified | loaded | released | cancelled
            $table->foreignId('picker_id')->nullable()->constrained('users');
            $table->timestamp('picked_at')->nullable();
            $table->foreignId('verifier_id')->nullable()->constrained('users');
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'pick_no'], 'pick_lists_branch_no_unique');
            $table->index(['branch_id', 'source_type', 'source_id'], 'pick_lists_source_idx');
            $table->index(['branch_id', 'status'], 'pick_lists_branch_status_idx');
        });

        Schema::create('pick_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pick_list_id')->constrained('pick_lists')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products');
            $table->foreignId('batch_id')->constrained('batches');
            $table->foreignId('location_id')->constrained('locations');
            $table->string('location_path', 120)->nullable();
            $table->integer('qty_units');
            $table->integer('picked_units')->nullable();
            $table->string('short_reason', 1)->nullable(); // S | D | L | O
            $table->integer('drop_sequence')->default(1);
            $table->integer('verified_units')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['pick_list_id', 'location_path'], 'pick_lines_list_path_idx');
            $table->index(['pick_list_id', 'drop_sequence'], 'pick_lines_list_drop_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pick_lines');
        Schema::dropIfExists('pick_lists');
    }
};
