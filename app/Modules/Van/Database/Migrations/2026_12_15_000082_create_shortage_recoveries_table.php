<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trip_settlements', function (Blueprint $table): void {
            $table->decimal('collections_of_old_debts', 18, 2)->default(0)->after('counted_bank');
        });

        Schema::create('shortage_recoveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('trip_id')->constrained('trips');
            $table->foreignId('trip_settlement_id')->constrained('trip_settlements');
            $table->foreignId('salesman_id')->constrained('users');
            $table->decimal('amount', 18, 2);
            $table->string('variance_type', 20)->default('cash'); // cash | stock | empties
            $table->string('policy', 40)->default('recover_from_salesman');
            $table->string('status', 20)->default('requested'); // requested | approved | deducted | waived
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'salesman_id', 'status'], 'shortage_rec_branch_salesman_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shortage_recoveries');

        Schema::table('trip_settlements', function (Blueprint $table): void {
            $table->dropColumn('collections_of_old_debts');
        });
    }
};
