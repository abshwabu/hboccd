<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opening_balances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->string('document_no', 64)->unique();
            $table->string('category', 40);
            $table->date('cutover_date');
            $table->string('natural_key', 191);
            $table->decimal('amount_etb', 18, 2)->default('0.00');
            $table->bigInteger('qty')->default(0);
            $table->string('status', 20)->default('posted');
            $table->json('payload')->nullable();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->useCurrent();
            $table->timestamps();

            $table->unique(['branch_id', 'category', 'natural_key'], 'opening_balances_unique_key');
            $table->index(['branch_id', 'category', 'cutover_date'], 'opening_balances_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('opening_balances');
    }
};
