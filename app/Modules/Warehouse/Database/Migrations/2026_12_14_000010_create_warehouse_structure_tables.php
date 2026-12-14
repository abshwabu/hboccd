<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('zones', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->string('code', 40);
            $table->string('name', 160);
            $table->string('type', 30); // main | sub_main | receiving | loading_bay | quarantine | empties | expired_hold | returns
            $table->boolean('is_active')->default(true);
            $table->timestamp('archived_at')->nullable()->index();
            $table->timestamps();

            $table->unique(['branch_id', 'code']);
            $table->index(['branch_id', 'type']);
        });

        Schema::create('locations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('zone_id')->constrained('zones')->cascadeOnDelete();
            $table->string('code', 60);
            $table->string('aisle', 20)->nullable();
            $table->string('rack', 20)->nullable();
            $table->string('level', 20)->nullable();
            $table->unsignedBigInteger('capacity_units')->default(0);
            $table->unsignedInteger('max_stack_height')->nullable();
            $table->integer('pick_priority')->default(100);
            $table->string('status', 20)->default('active'); // active | inactive | blocked
            $table->json('shareable_rule')->nullable();
            $table->timestamp('archived_at')->nullable()->index();
            $table->timestamps();

            $table->unique(['branch_id', 'code']);
            $table->index(['zone_id', 'status', 'pick_priority']);
        });

        Schema::create('batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained('products');
            $table->string('batch_code', 80);
            $table->date('production_date')->nullable();
            $table->date('expiry_date');
            $table->timestamp('blocked_at')->nullable();
            $table->string('blocked_reason', 255)->nullable();
            $table->timestamps();

            $table->unique(['product_id', 'batch_code']);
            $table->index(['product_id', 'expiry_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('batches');
        Schema::dropIfExists('locations');
        Schema::dropIfExists('zones');
    }
};
