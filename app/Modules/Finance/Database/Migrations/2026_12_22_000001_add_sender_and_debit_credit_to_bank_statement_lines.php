<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bank_statement_lines', function (Blueprint $table): void {
            $table->string('sender_name', 160)->nullable()->after('bank_account_id');
            $table->decimal('debit', 18, 2)->default('0.00')->after('amount');
            $table->decimal('credit', 18, 2)->default('0.00')->after('debit');
        });
    }

    public function down(): void
    {
        Schema::table('bank_statement_lines', function (Blueprint $table): void {
            $table->dropColumn(['sender_name', 'debit', 'credit']);
        });
    }
};
