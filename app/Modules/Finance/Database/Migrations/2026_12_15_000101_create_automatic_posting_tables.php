<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_mappings', function (Blueprint $table): void {
            $table->id();
            $table->string('event_key', 80);
            $table->foreignId('branch_id')->nullable()->constrained('branches');
            $table->foreignId('debit_account_id')->constrained('accounts');
            $table->foreignId('credit_account_id')->constrained('accounts');
            $table->json('params')->nullable();
            $table->timestamps();

            $table->unique(['event_key', 'branch_id']);
        });

        Schema::create('inventory_costs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('product_id')->constrained('products');
            $table->bigInteger('qty_on_hand_units')->default(0);
            $table->decimal('total_cost_etb', 18, 2)->default(0);
            $table->decimal('weighted_avg_unit_cost', 18, 4)->default(0);
            $table->timestamps();

            $table->unique(['branch_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_costs');
        Schema::dropIfExists('account_mappings');
    }
};
