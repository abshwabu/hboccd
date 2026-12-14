<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gate_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->string('gate_log_no', 32)->unique();
            $table->timestamp('arrived_at');
            $table->string('truck_plate', 40);
            $table->string('driver_name', 120);
            $table->string('driver_id_number', 60);
            $table->string('load_number', 60)->nullable();
            $table->string('seal_number', 60)->nullable();
            $table->json('documents_received');
            $table->foreignId('po_id')->nullable()->constrained('purchase_orders');
            $table->string('status', 24)->default('arrived');
            $table->foreignId('security_user_id')->constrained('users');
            $table->timestamp('admitted_at')->nullable();
            $table->timestamp('offloading_started_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->uuid('client_uuid')->nullable()->unique();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'status']);
            $table->index(['branch_id', 'arrived_at']);
            $table->index(['branch_id', 'truck_plate']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gate_logs');
    }
};
