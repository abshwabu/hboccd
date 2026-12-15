<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pay_components', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 120);
            $table->string('kind', 24); // earning | deduction
            $table->boolean('taxable')->default(true);
            $table->boolean('pensionable')->default(false);
            $table->string('formula_type', 24)->default('fixed'); // fixed | percent_of_basic | per_hour
            $table->decimal('default_value', 18, 4)->default(0);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('income_tax_bands', function (Blueprint $table): void {
            $table->id();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->decimal('from_amount', 18, 2);
            $table->decimal('to_amount', 18, 2)->nullable();
            $table->decimal('rate_pct', 6, 2);
            $table->decimal('deduction', 18, 2)->default(0);
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamps();

            $table->index(['effective_from', 'from_amount']);
        });

        Schema::create('pension_rates', function (Blueprint $table): void {
            $table->id();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->decimal('employee_pct', 6, 2);
            $table->decimal('employer_pct', 6, 2);
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamps();
        });

        Schema::create('overtime_rules', function (Blueprint $table): void {
            $table->id();
            $table->string('day_type', 24); // weekday | weekend | holiday
            $table->decimal('multiplier', 6, 2);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamps();
        });

        Schema::create('salary_structures', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('employee_id')->constrained('employees');
            $table->decimal('basic', 18, 2);
            $table->json('components')->nullable();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'employee_id', 'effective_from']);
        });

        Schema::create('loans_advances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('employee_id')->constrained('employees');
            $table->decimal('amount', 18, 2);
            $table->decimal('monthly_deduction', 18, 2);
            $table->decimal('balance', 18, 2);
            $table->string('status', 24)->default('active'); // active | settled
            $table->timestamps();

            $table->index(['branch_id', 'employee_id', 'status']);
        });

        Schema::create('hr_shortage_recoveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('employee_id')->constrained('employees');
            $table->unsignedBigInteger('van_shortage_recovery_id')->nullable();
            $table->decimal('amount', 18, 2);
            $table->string('status', 24)->default('pending'); // pending | approved | deducted
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('deducted_in_payroll_run_id')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'employee_id', 'status']);
        });

        Schema::create('payroll_runs', function (Blueprint $table): void {
            $table->id();
            $table->string('run_no', 64)->unique();
            $table->foreignId('branch_id')->constrained('branches');
            $table->string('period', 7); // YYYY-MM
            $table->date('pay_date');
            $table->string('status', 24)->default('draft'); // draft | calculated | approved | posted
            $table->foreignId('proposed_by')->nullable()->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->json('exceptions')->nullable();
            $table->json('totals')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'period']);
        });

        Schema::create('payslips', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('payroll_run_id')->constrained('payroll_runs');
            $table->foreignId('employee_id')->constrained('employees');
            $table->json('lines');
            $table->decimal('gross', 18, 2);
            $table->decimal('taxable', 18, 2);
            $table->decimal('income_tax', 18, 2);
            $table->decimal('pension_employee', 18, 2);
            $table->decimal('pension_employer', 18, 2);
            $table->decimal('loans_deducted', 18, 2)->default(0);
            $table->decimal('shortages_deducted', 18, 2)->default(0);
            $table->decimal('other_deductions', 18, 2)->default(0);
            $table->decimal('net', 18, 2);
            $table->timestamps();

            $table->unique(['payroll_run_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payslips');
        Schema::dropIfExists('payroll_runs');
        Schema::dropIfExists('hr_shortage_recoveries');
        Schema::dropIfExists('loans_advances');
        Schema::dropIfExists('salary_structures');
        Schema::dropIfExists('overtime_rules');
        Schema::dropIfExists('pension_rates');
        Schema::dropIfExists('income_tax_bands');
        Schema::dropIfExists('pay_components');
    }
};
