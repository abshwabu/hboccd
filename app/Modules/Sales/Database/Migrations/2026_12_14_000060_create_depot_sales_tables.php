<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('queue_tickets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->string('number', 30);
            $table->foreignId('customer_id')->nullable()->constrained('customers');
            $table->string('walk_in_id_number', 60)->nullable();
            $table->timestamp('issued_at');
            $table->string('status', 30)->default('waiting');
            $table->foreignId('served_by')->nullable()->constrained('users');
            $table->timestamp('served_at')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'status', 'issued_at'], 'queue_tickets_branch_status_idx');
        });

        Schema::create('sales_orders', function (Blueprint $table): void {
            $table->id();
            $table->string('order_no', 40);
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('queue_ticket_id')->nullable()->constrained('queue_tickets');
            $table->foreignId('customer_id')->nullable()->constrained('customers');
            $table->string('walk_in_name', 150)->nullable();
            $table->string('walk_in_id_number', 60)->nullable();
            $table->string('status', 30)->default('entered');
            $table->string('channel', 30)->default('depot');
            $table->decimal('goods_pre_vat', 18, 2)->default(0);
            $table->decimal('vat_total', 18, 2)->default(0);
            $table->decimal('goods_incl_vat', 18, 2)->default(0);
            $table->boolean('requires_large_order_approval')->default(false);
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'order_no'], 'sales_orders_branch_no_unique');
            $table->index(['branch_id', 'status'], 'sales_orders_branch_status_idx');
            $table->index(['branch_id', 'customer_id'], 'sales_orders_branch_customer_idx');
        });

        Schema::create('sales_order_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sales_order_id')->constrained('sales_orders')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products');
            $table->integer('qty_cases')->default(0);
            $table->integer('qty_loose')->default(0);
            $table->decimal('unit_price_pre_vat', 18, 4)->default(0);
            $table->string('price_source', 20)->default('standard');
            $table->decimal('vat', 18, 2)->default(0);
            $table->decimal('line_total', 18, 2)->default(0);
            $table->unsignedBigInteger('promotion_id')->nullable();
            $table->timestamps();

            $table->index(['sales_order_id', 'product_id'], 'sales_order_lines_order_product_idx');
        });

        Schema::create('sales_invoices', function (Blueprint $table): void {
            $table->id();
            $table->string('invoice_no', 40);
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('order_id')->nullable()->constrained('sales_orders');
            $table->foreignId('customer_id')->nullable()->constrained('customers');
            $table->string('walk_in_name', 150)->nullable();
            $table->string('walk_in_id_number', 60)->nullable();
            $table->string('channel', 30)->default('depot');
            $table->string('fs_number', 60)->nullable();
            $table->string('status', 20)->default('draft');
            $table->decimal('goods_pre_vat', 18, 2)->default(0);
            $table->decimal('vat_total', 18, 2)->default(0);
            $table->decimal('goods_incl_vat', 18, 2)->default(0);
            $table->decimal('deposit_total', 18, 2)->default(0);
            $table->decimal('empties_credit_total', 18, 2)->default(0);
            $table->decimal('net_due', 18, 2)->default(0);
            $table->date('due_date')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->foreignId('posted_by')->nullable()->constrained('users');
            $table->timestamp('posted_at')->nullable();
            $table->unsignedBigInteger('reversed_by_id')->nullable();
            $table->unsignedBigInteger('reversal_of_id')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'invoice_no'], 'sales_invoices_branch_no_unique');
            $table->index(['branch_id', 'status'], 'sales_invoices_branch_status_idx');
            $table->index(['branch_id', 'customer_id', 'due_date'], 'sales_invoices_customer_due_idx');
        });

        Schema::create('sales_invoice_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sales_invoice_id')->constrained('sales_invoices')->cascadeOnDelete();
            $table->string('line_type', 20);
            $table->foreignId('product_id')->nullable()->constrained('products');
            $table->foreignId('returnable_item_id')->nullable()->constrained('returnable_items');
            $table->string('description', 200)->nullable();
            $table->integer('qty')->default(0);
            $table->string('unit', 30)->default('case');
            $table->decimal('unit_price', 18, 4)->default(0);
            $table->decimal('amount', 18, 2)->default(0);
            $table->timestamps();

            $table->index(['sales_invoice_id', 'line_type'], 'sales_invoice_lines_inv_type_idx');
        });

        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->string('payment_no', 40);
            $table->foreignId('invoice_id')->nullable()->constrained('sales_invoices');
            $table->foreignId('customer_id')->nullable()->constrained('customers');
            $table->string('method', 20);
            $table->foreignId('bank_account_id')->nullable()->constrained('bank_accounts');
            $table->string('transaction_ref', 100)->nullable();
            $table->decimal('amount', 18, 2);
            $table->string('status', 20)->default('unconfirmed');
            $table->foreignId('received_by')->nullable()->constrained('users');
            $table->foreignId('confirmed_by')->nullable()->constrained('users');
            $table->timestamp('confirmed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'payment_no'], 'payments_branch_no_unique');
            $table->index(['branch_id', 'method', 'status'], 'payments_branch_method_status_idx');
            $table->index(['invoice_id', 'status'], 'payments_invoice_status_idx');
        });

        Schema::create('payment_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('payment_id')->constrained('payments')->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained('sales_invoices');
            $table->decimal('amount', 18, 2);
            $table->timestamp('allocated_at');
            $table->timestamps();

            $table->index(['payment_id', 'invoice_id'], 'payment_allocations_pay_inv_idx');
        });

        Schema::create('gate_passes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->string('pass_no', 40);
            $table->foreignId('sales_order_id')->nullable()->constrained('sales_orders');
            $table->foreignId('sales_invoice_id')->nullable()->constrained('sales_invoices');
            $table->foreignId('customer_id')->nullable()->constrained('customers');
            $table->string('walk_in_name', 150)->nullable();
            $table->string('vehicle_plate', 30)->nullable();
            $table->string('status', 20)->default('issued');
            $table->foreignId('issued_by')->nullable()->constrained('users');
            $table->timestamp('issued_at');
            $table->foreignId('exited_by')->nullable()->constrained('users');
            $table->timestamp('exited_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'pass_no'], 'gate_passes_branch_no_unique');
            $table->index(['branch_id', 'status'], 'gate_passes_branch_status_idx');
        });

        Schema::create('day_closings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->date('business_date');
            $table->decimal('expected_cash', 18, 2)->default(0);
            $table->decimal('counted_cash', 18, 2)->default(0);
            $table->decimal('cash_variance', 18, 2)->default(0);
            $table->decimal('expected_bank', 18, 2)->default(0);
            $table->decimal('confirmed_bank', 18, 2)->default(0);
            $table->decimal('bank_variance', 18, 2)->default(0);
            $table->foreignId('checklist_run_id')->nullable()->constrained('checklist_runs');
            $table->string('status', 20)->default('open');
            $table->foreignId('cashier_id')->nullable()->constrained('users');
            $table->foreignId('supervisor_id')->nullable()->constrained('users');
            $table->timestamp('closed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'business_date'], 'day_closings_branch_date_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('day_closings');
        Schema::dropIfExists('gate_passes');
        Schema::dropIfExists('payment_allocations');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('sales_invoice_lines');
        Schema::dropIfExists('sales_invoices');
        Schema::dropIfExists('sales_order_lines');
        Schema::dropIfExists('sales_orders');
        Schema::dropIfExists('queue_tickets');
    }
};
