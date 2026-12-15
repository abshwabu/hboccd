<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_exceptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('customer_id')->constrained('customers');
            $table->foreignId('invoice_id')->nullable()->constrained('sales_invoices');
            $table->foreignId('requested_by')->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamp('approved_at')->nullable();
            $table->text('reason');
            $table->timestamp('expires_at');
            $table->boolean('single_use')->default(true);
            $table->timestamp('consumed_at')->nullable();
            $table->string('status', 24)->default('pending');
            $table->timestamps();

            $table->index(['branch_id', 'customer_id', 'status']);
            $table->index(['branch_id', 'expires_at']);
        });

        Schema::table('customers', function (Blueprint $table): void {
            $table->date('next_review_date')->nullable()->after('credit_blocked_at');
            $table->timestamp('last_reviewed_at')->nullable()->after('next_review_date');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->dropColumn(['next_review_date', 'last_reviewed_at']);
        });

        Schema::dropIfExists('credit_exceptions');
    }
};
