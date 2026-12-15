<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promotions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches');
            $table->string('name', 160);
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('rule_type', 32); // percent_discount | free_cases | fixed_price
            $table->json('params');          // e.g. {percent: 10}, {buy_cases: 10, free_cases: 1}, {fixed_price_pre_vat: "580.0000"}
            $table->json('product_scope')->nullable();  // null = all products, or list<int> product_ids
            $table->json('customer_scope')->nullable(); // null = all customers, or list<int> customer_ids
            $table->unsignedInteger('priority')->default(100);
            $table->boolean('stackable')->default(false);
            $table->string('status', 24)->default('active'); // draft | active | paused | ended
            $table->text('description')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'status', 'starts_at', 'ends_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promotions');
    }
};
