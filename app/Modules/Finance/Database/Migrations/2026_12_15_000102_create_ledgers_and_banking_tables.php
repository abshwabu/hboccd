<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_statement_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('bank_account_id')->constrained('bank_accounts');
            $table->date('statement_date');
            $table->string('reference', 120);
            $table->text('description')->nullable();
            $table->decimal('amount', 18, 2);
            $table->foreignId('matched_journal_line_id')->nullable()->constrained('journal_lines');
            $table->timestamp('matched_at')->nullable();
            $table->foreignId('matched_by')->nullable()->constrained('users');
            $table->string('status', 24)->default('unmatched'); // unmatched | matched
            $table->timestamps();

            $table->index(['branch_id', 'bank_account_id', 'status']);
        });

        Schema::create('operating_expenses', function (Blueprint $table): void {
            $table->id();
            $table->string('expense_no', 64)->unique();
            $table->foreignId('branch_id')->constrained('branches');
            $table->string('category', 64);
            $table->string('account_code', 32)->default('6070');
            $table->string('payment_method', 24)->default('petty_cash'); // petty_cash | cash | bank
            $table->decimal('amount', 18, 2);
            $table->string('receipt_attachment', 500)->nullable();
            $table->text('description');
            $table->string('status', 24)->default('draft'); // draft | approved | posted | rejected
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('journal_id')->nullable()->constrained('journals');
            $table->timestamps();

            $table->index(['branch_id', 'status']);
        });

        Schema::create('fixed_assets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->string('asset_code', 64)->unique();
            $table->string('name', 160);
            $table->string('category', 64);
            $table->date('acquisition_date');
            $table->decimal('cost', 18, 2);
            $table->decimal('salvage_value', 18, 2)->default(0);
            $table->unsignedInteger('useful_life_months');
            $table->decimal('accumulated_depreciation', 18, 2)->default(0);
            $table->string('status', 24)->default('active'); // active | disposed
            $table->timestamps();

            $table->index(['branch_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fixed_assets');
        Schema::dropIfExists('operating_expenses');
        Schema::dropIfExists('bank_statement_lines');
    }
};
