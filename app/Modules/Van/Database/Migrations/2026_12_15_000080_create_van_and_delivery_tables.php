<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trips', function (Blueprint $table): void {
            $table->id();
            $table->string('trip_no', 40);
            $table->foreignId('branch_id')->constrained('branches');
            $table->string('trip_type', 20)->default('van'); // van | delivery
            $table->string('vehicle', 40);
            $table->foreignId('salesman_id')->constrained('users');
            $table->foreignId('route_id')->nullable()->constrained('routes');
            $table->date('trip_date');
            $table->string('status', 20)->default('requested'); // requested | loaded | released | on_route | returned | counted | settled | signed
            $table->unsignedBigInteger('dispatch_sheet_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'trip_no'], 'trips_branch_no_unique');
            $table->index(['branch_id', 'status', 'trip_date'], 'trips_branch_status_date_idx');
            $table->index(['branch_id', 'salesman_id'], 'trips_branch_salesman_idx');
        });

        Schema::create('trip_load_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('trip_id')->constrained('trips')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products');
            $table->integer('opening_units')->default(0);
            $table->integer('topup_units')->default(0);
            $table->integer('midday_return_units')->default(0);
            $table->integer('breakage_units')->default(0);
            $table->integer('counted_on_return_units')->nullable();
            $table->timestamps();

            $table->unique(['trip_id', 'product_id'], 'trip_load_lines_trip_product_unique');
        });

        Schema::create('trip_empties_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('trip_id')->constrained('trips')->cascadeOnDelete();
            $table->foreignId('returnable_item_id')->constrained('returnable_items');
            $table->integer('opening_qty')->default(0);
            $table->integer('counted_qty')->nullable();
            $table->string('condition', 20)->default('good'); // good | damaged | foreign | broken
            $table->timestamps();

            $table->index(['trip_id', 'returnable_item_id'], 'trip_empties_lines_trip_item_idx');
        });

        Schema::create('trip_breakages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('trip_id')->constrained('trips')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products');
            $table->integer('qty');
            $table->string('reason', 255);
            $table->string('photo', 255)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users');
            $table->timestamps();

            $table->index(['branch_id', 'trip_id'], 'trip_breakages_branch_trip_idx');
        });

        Schema::create('trip_expenses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('trip_id')->constrained('trips')->cascadeOnDelete();
            $table->string('category', 60);
            $table->decimal('amount', 18, 2);
            $table->string('receipt_photo', 255)->nullable();
            $table->boolean('within_cap')->default(true);
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'trip_id'], 'trip_expenses_branch_trip_idx');
        });

        Schema::create('trip_incidents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('trip_id')->constrained('trips')->cascadeOnDelete();
            $table->string('type', 30); // breakdown | accident | theft
            $table->string('police_report_ref', 100)->nullable();
            $table->json('supervisor_count')->nullable();
            $table->string('insurance_claim_status', 30)->default('none'); // none | filed | under_review | settled | rejected
            $table->text('description')->nullable();
            $table->foreignId('reported_by')->nullable()->constrained('users');
            $table->timestamps();

            $table->index(['branch_id', 'trip_id'], 'trip_incidents_branch_trip_idx');
        });

        Schema::create('trip_settlements', function (Blueprint $table): void {
            $table->id();
            $table->string('settlement_no', 40);
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('trip_id')->unique()->constrained('trips');
            $table->json('expected_values_snapshot');
            $table->decimal('counted_cash', 18, 2)->default(0);
            $table->decimal('counted_bank', 18, 2)->default(0);
            $table->json('variances')->nullable();
            $table->string('status', 20)->default('draft'); // draft | posted | signed
            $table->json('signoffs')->nullable();
            $table->foreignId('posted_by')->nullable()->constrained('users');
            $table->timestamp('posted_at')->nullable();
            $table->unsignedBigInteger('reversed_by_id')->nullable();
            $table->unsignedBigInteger('reversal_of_id')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'settlement_no'], 'trip_settlements_branch_no_unique');
        });

        Schema::create('credit_sale_declarations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('trip_id')->constrained('trips')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('customers');
            $table->json('lines');
            $table->decimal('goods_value', 18, 2)->default(0);
            $table->decimal('deposit_value', 18, 2)->default(0);
            $table->decimal('empties_credit_value', 18, 2)->default(0);
            $table->decimal('net_amount', 18, 2)->default(0);
            $table->json('empties_returned_by_customer')->nullable();
            $table->string('supporting_invoice_no', 60)->nullable();
            $table->unsignedBigInteger('sales_invoice_id')->nullable();
            $table->string('status', 20)->default('declared'); // declared | verified | invoiced | rejected
            $table->timestamps();

            $table->index(['branch_id', 'trip_id'], 'credit_decl_branch_trip_idx');
            $table->index(['branch_id', 'customer_id'], 'credit_decl_branch_cust_idx');
        });

        Schema::create('delivery_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('trip_id')->constrained('trips')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('customers');
            $table->json('lines');
            $table->unsignedBigInteger('sales_order_id')->nullable();
            $table->unsignedBigInteger('sales_invoice_id')->nullable();
            $table->integer('drop_sequence')->default(1);
            $table->string('status', 20)->default('planned'); // planned | delivered | failed | returned
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'trip_id'], 'delivery_orders_branch_trip_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_orders');
        Schema::dropIfExists('credit_sale_declarations');
        Schema::dropIfExists('trip_settlements');
        Schema::dropIfExists('trip_incidents');
        Schema::dropIfExists('trip_expenses');
        Schema::dropIfExists('trip_breakages');
        Schema::dropIfExists('trip_empties_lines');
        Schema::dropIfExists('trip_load_lines');
        Schema::dropIfExists('trips');
    }
};
