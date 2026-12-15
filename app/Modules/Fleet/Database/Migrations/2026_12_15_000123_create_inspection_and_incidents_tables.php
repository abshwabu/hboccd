<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pre_trip_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('vehicle_type', 40)->unique();
            $table->json('items'); // list<{key: string, label: string, critical: bool}>
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('incidents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('vehicle_id')->constrained('vehicles');
            $table->foreignId('trip_id')->nullable()->constrained('trips');
            $table->foreignId('trip_incident_id')->nullable()->constrained('trip_incidents');
            $table->string('type', 24); // accident | theft | breakdown
            $table->timestamp('occurred_at');
            $table->string('location', 200);
            $table->text('description');
            $table->string('police_report_ref', 120)->nullable();
            $table->string('insurance_claim_ref', 120)->nullable();
            $table->string('insurance_claim_status', 32)->default('none');
            $table->decimal('estimated_loss', 18, 2)->default(0);
            $table->json('photos')->nullable();
            $table->foreignId('supervisor_id')->nullable()->constrained('users');
            $table->timestamps();

            $table->index(['branch_id', 'vehicle_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('incidents');
        Schema::dropIfExists('pre_trip_templates');
    }
};
