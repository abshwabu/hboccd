<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gate_passes', function (Blueprint $table): void {
            $table->foreignId('dispatch_sheet_id')->nullable()->after('sales_invoice_id')->constrained('dispatch_sheets');
            $table->string('driver', 160)->nullable()->after('vehicle_plate');
            $table->json('load_summary')->nullable()->after('driver');
            $table->timestamp('released_at')->nullable()->after('issued_at');
            $table->unsignedInteger('odometer_out')->nullable()->after('released_at');
            $table->unsignedInteger('odometer_in')->nullable()->after('odometer_out');
            $table->foreignId('security_user_id')->nullable()->after('exited_by')->constrained('users');
            $table->foreignId('inspection_checklist_run_id')->nullable()->after('security_user_id')->constrained('checklist_runs');
            $table->string('qr_token', 80)->nullable()->after('pass_no')->index();
        });
    }

    public function down(): void
    {
        Schema::table('gate_passes', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('inspection_checklist_run_id');
            $table->dropConstrainedForeignId('security_user_id');
            $table->dropConstrainedForeignId('dispatch_sheet_id');
            $table->dropColumn([
                'driver',
                'load_summary',
                'released_at',
                'odometer_out',
                'odometer_in',
                'qr_token',
            ]);
        });
    }
};
