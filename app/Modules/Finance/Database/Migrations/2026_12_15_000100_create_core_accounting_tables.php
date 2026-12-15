<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 160);
            $table->string('type', 24); // asset | liability | equity | income | expense
            $table->foreignId('parent_id')->nullable()->constrained('accounts');
            $table->foreignId('bank_account_id')->nullable()->constrained('bank_accounts');
            $table->boolean('is_postable')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['type', 'is_active']);
        });

        Schema::create('cost_centres', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->string('channel', 24); // depot | van | delivery | admin
            $table->string('code', 32)->unique();
            $table->string('name', 120);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['branch_id', 'channel']);
        });

        Schema::create('fiscal_years', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 64)->unique();
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 24)->default('open'); // open | closed | locked
            $table->timestamps();
        });

        Schema::create('fiscal_periods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('fiscal_year_id')->constrained('fiscal_years');
            $table->unsignedTinyInteger('period_no');
            $table->string('name', 64);
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 24)->default('open'); // open | closed | locked
            $table->timestamps();

            $table->unique(['fiscal_year_id', 'period_no']);
            $table->index(['start_date', 'end_date', 'status']);
        });

        Schema::create('journals', function (Blueprint $table): void {
            $table->id();
            $table->string('journal_no', 64)->unique();
            $table->foreignId('branch_id')->constrained('branches');
            $table->date('date');
            $table->foreignId('fiscal_period_id')->nullable()->constrained('fiscal_periods');
            $table->string('source_type', 120)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('status', 24)->default('posted'); // posted | reversed
            $table->foreignId('reverses_journal_id')->nullable()->constrained('journals');
            $table->foreignId('reversed_by_journal_id')->nullable()->constrained('journals');
            $table->decimal('total_debit', 18, 2);
            $table->decimal('total_credit', 18, 2);
            $table->text('memo')->nullable();
            $table->foreignId('posted_by')->nullable()->constrained('users');
            $table->timestamp('posted_at')->useCurrent();
            $table->timestamps();

            $table->index(['branch_id', 'date', 'status']);
            $table->index(['source_type', 'source_id']);
        });

        Schema::create('journal_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained('journals');
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('account_id')->constrained('accounts');
            $table->foreignId('cost_centre_id')->nullable()->constrained('cost_centres');
            $table->decimal('debit', 18, 2)->default(0);
            $table->decimal('credit', 18, 2)->default(0);
            $table->string('party_type', 64)->nullable();
            $table->unsignedBigInteger('party_id')->nullable();
            $table->string('memo', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['branch_id', 'account_id']);
            $table->index(['party_type', 'party_id']);
        });

        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE journals ADD CONSTRAINT chk_journals_balanced CHECK (total_debit = total_credit AND total_debit > 0)');
            DB::statement('ALTER TABLE journal_lines ADD CONSTRAINT chk_journal_lines_side CHECK (debit >= 0 AND credit >= 0 AND (debit > 0 OR credit > 0) AND NOT (debit > 0 AND credit > 0))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journals');
        Schema::dropIfExists('fiscal_periods');
        Schema::dropIfExists('fiscal_years');
        Schema::dropIfExists('cost_centres');
        Schema::dropIfExists('accounts');
    }
};
