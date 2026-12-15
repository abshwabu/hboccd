<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicles', function (Blueprint $table): void {
            $table->id();
            $table->string('plate', 32)->unique();
            $table->string('type', 40)->default('van'); // van | truck | forklift | pickup
            $table->string('make_model', 120);
            $table->foreignId('branch_id')->constrained('branches');
            $table->unsignedInteger('capacity_units')->default(0);
            $table->decimal('capacity_kg', 10, 2)->default(0);
            $table->decimal('weight_limit_kg', 10, 2)->default(0);
            $table->string('status', 24)->default('active'); // active | in_service | maintenance | retired
            $table->foreignId('assigned_driver_id')->nullable()->constrained('employees');
            $table->date('insurance_expires_on')->nullable();
            $table->date('roadworthiness_expires_on')->nullable();
            $table->date('last_service_on')->nullable();
            $table->unsignedBigInteger('odometer_km')->default(0);
            $table->timestamps();

            $table->index(['branch_id', 'status']);
        });

        if (! Schema::hasColumn('dispatch_sheets', 'vehicle_id')) {
            Schema::table('dispatch_sheets', function (Blueprint $table): void {
                $table->foreignId('vehicle_id')->nullable()->after('vehicle')->constrained('vehicles');
            });
        }

        if (! Schema::hasColumn('trips', 'vehicle_id')) {
            Schema::table('trips', function (Blueprint $table): void {
                $table->foreignId('vehicle_id')->nullable()->after('vehicle')->constrained('vehicles');
            });
        }
    }

    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('vehicle_id');
        });

        Schema::table('dispatch_sheets', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('vehicle_id');
        });

        Schema::dropIfExists('vehicles');
    }
};
