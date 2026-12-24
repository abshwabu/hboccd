<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('payments', 'receipt_photo')) {
            Schema::table('payments', function (Blueprint $table): void {
                $table->string('receipt_photo', 500)->nullable()->after('transaction_ref');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('payments', 'receipt_photo')) {
            Schema::table('payments', function (Blueprint $table): void {
                $table->dropColumn('receipt_photo');
            });
        }
    }
};
