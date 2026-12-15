<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fuel_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('vehicle_id')->constrained('vehicles');
            $table->date('date');
            $table->decimal('litres', 10, 2);
            $table->decimal('unit_price', 18, 4);
            $table->decimal('total', 18, 2);
            $table->unsignedBigInteger('odometer_km');
            $table->string('station', 160);
            $table->string('receipt_photo', 500)->nullable();
            $table->foreignId('trip_id')->nullable()->constrained('trips');
            $table->foreignId('entered_by')->constrained('users');
            $table->decimal('km_per_litre', 10, 2)->nullable();
            $table->boolean('odometer_flag')->default(false);
            $table->boolean('abnormal_economy_flag')->default(false);
            $table->text('flag_notes')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'vehicle_id', 'date']);
        });

        Schema::table('trips', function (Blueprint $table): void {
            if (! Schema::hasColumn('trips', 'odometer_out')) {
                $table->unsignedBigInteger('odometer_out')->nullable()->after('vehicle_id');
            }
            if (! Schema::hasColumn('trips', 'odometer_in')) {
                $table->unsignedBigInteger('odometer_in')->nullable()->after('odometer_out');
            }
            if (! Schema::hasColumn('trips', 'distance_km')) {
                $table->unsignedInteger('distance_km')->nullable()->after('odometer_in');
            }
        });
    }

    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table): void {
            $table->dropColumn(['odometer_out', 'odometer_in', 'distance_km']);
        });

        Schema::dropIfExists('fuel_logs');
    }
};
