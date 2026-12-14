<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_orders', function (Blueprint $table): void {
            $table->timestamp('paid_at')->nullable()->after('approved_at');
            $table->json('reservation_allocations')->nullable()->after('paid_at');
            $table->text('price_dispute_note')->nullable()->after('notes');
            $table->foreignId('unconfirmed_bank_exception_by')->nullable()->after('price_dispute_note')->constrained('users');
            $table->text('unconfirmed_bank_exception_reason')->nullable()->after('unconfirmed_bank_exception_by');
            $table->foreignId('credit_exception_by')->nullable()->after('unconfirmed_bank_exception_reason')->constrained('users');
            $table->text('credit_exception_reason')->nullable()->after('credit_exception_by');
            $table->foreignId('voided_by')->nullable()->after('credit_exception_reason')->constrained('users');
            $table->foreignId('void_approved_by')->nullable()->after('voided_by')->constrained('users');
            $table->text('void_reason')->nullable()->after('void_approved_by');
            $table->timestamp('voided_at')->nullable()->after('void_reason');
        });

        Schema::table('sales_invoices', function (Blueprint $table): void {
            $table->foreignId('void_requested_by')->nullable()->after('reversal_of_id')->constrained('users');
            $table->foreignId('void_approved_by')->nullable()->after('void_requested_by')->constrained('users');
            $table->text('void_reason')->nullable()->after('void_approved_by');
        });
    }

    public function down(): void
    {
        Schema::table('sales_invoices', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('void_approved_by');
            $table->dropConstrainedForeignId('void_requested_by');
            $table->dropColumn('void_reason');
        });

        Schema::table('sales_orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('void_approved_by');
            $table->dropConstrainedForeignId('voided_by');
            $table->dropConstrainedForeignId('credit_exception_by');
            $table->dropConstrainedForeignId('unconfirmed_bank_exception_by');
            $table->dropColumn([
                'paid_at',
                'reservation_allocations',
                'price_dispute_note',
                'unconfirmed_bank_exception_reason',
                'credit_exception_reason',
                'void_reason',
                'voided_at',
            ]);
        });
    }
};
