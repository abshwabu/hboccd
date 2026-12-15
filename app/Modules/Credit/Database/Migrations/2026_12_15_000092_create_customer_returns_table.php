<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_returns', function (Blueprint $table): void {
            $table->id();
            $table->string('return_no', 64)->unique();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('customer_id')->constrained('customers');
            $table->foreignId('invoice_id')->constrained('sales_invoices');
            $table->timestamp('reported_at');
            $table->string('reason', 32);
            $table->json('evidence_attachments');
            $table->json('lines');
            $table->decimal('credit_amount', 18, 2)->default(0);
            $table->string('status', 24)->default('requested');
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('supervisor_id')->nullable()->constrained('users');
            $table->timestamp('approved_at')->nullable();
            $table->json('quarantine_case_ids')->nullable();
            $table->string('decision', 24)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->string('credit_note_no', 64)->nullable();
            $table->timestamp('credited_at')->nullable();
            $table->string('credit_target', 24)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'customer_id', 'status']);
            $table->index(['branch_id', 'invoice_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_returns');
    }
};
