<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cheques', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('customer_id')->constrained('customers');
            $table->foreignId('payment_id')->nullable()->constrained('payments');
            $table->string('cheque_no', 64);
            $table->string('bank', 120);
            $table->decimal('amount', 18, 2);
            $table->timestamp('received_at');
            $table->date('due_date');
            $table->string('status', 24)->default('received');
            $table->timestamp('deposited_at')->nullable();
            $table->timestamp('cleared_at')->nullable();
            $table->timestamp('bounced_at')->nullable();
            $table->text('bounce_reason')->nullable();
            $table->foreignId('recorded_by')->constrained('users');
            $table->timestamps();

            $table->unique(['branch_id', 'cheque_no', 'bank']);
            $table->index(['branch_id', 'status', 'due_date']);
        });

        Schema::create('customer_prepaid_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('customer_id')->constrained('customers');
            $table->decimal('amount', 18, 2);
            $table->decimal('running_balance', 18, 2);
            $table->string('document_type', 64);
            $table->unsignedBigInteger('document_id')->nullable();
            $table->string('document_no', 64)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['branch_id', 'customer_id', 'id']);
        });

        Schema::table('payment_allocations', function (Blueprint $table): void {
            $table->text('allocation_reason')->nullable()->after('allocated_at');
        });
    }

    public function down(): void
    {
        Schema::table('payment_allocations', function (Blueprint $table): void {
            $table->dropColumn('allocation_reason');
        });

        Schema::dropIfExists('customer_prepaid_entries');
        Schema::dropIfExists('cheques');
    }
};
