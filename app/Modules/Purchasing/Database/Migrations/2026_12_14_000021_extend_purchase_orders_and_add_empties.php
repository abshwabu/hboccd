<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table): void {
            $table->date('order_date')->nullable()->after('plant_id');
            $table->string('load_number', 80)->nullable()->after('order_date');
            $table->string('fiscal_invoice_no', 80)->nullable()->after('load_number');
            $table->foreignId('delivery_zone_id')->nullable()->after('expected_date')->constrained('zones')->nullOnDelete();
            $table->date('confirmed_delivery_date')->nullable()->after('confirmed_at');
            $table->decimal('total_ex_vat', 18, 2)->default('0.00')->after('confirmed_delivery_date');
            $table->decimal('total_incl_vat', 18, 2)->default('0.00')->after('total_ex_vat');
            $table->boolean('is_unusual')->default(false)->after('total_incl_vat');
            $table->boolean('requires_gm_approval')->default(false)->after('is_unusual');
        });

        Schema::table('purchase_order_lines', function (Blueprint $table): void {
            $table->decimal('line_total', 18, 2)->default('0.00')->after('service_charge_per_case');
            $table->string('price_override_reason', 255)->nullable()->after('line_total');
            $table->foreignId('price_overridden_by')->nullable()->after('price_override_reason')->constrained('users')->nullOnDelete();
            $table->string('remarks', 255)->nullable()->after('notes');
        });

        Schema::create('purchase_order_empties', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders')->cascadeOnDelete();
            $table->foreignId('empty_case_product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->foreignId('returnable_item_id')->nullable()->constrained('returnable_items')->nullOnDelete();
            $table->unsignedInteger('qty');
            $table->string('remarks', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_order_empties');

        Schema::table('purchase_order_lines', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('price_overridden_by');
            $table->dropColumn(['line_total', 'price_override_reason', 'remarks']);
        });

        Schema::table('purchase_orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('delivery_zone_id');
            $table->dropColumn([
                'order_date',
                'load_number',
                'fiscal_invoice_no',
                'confirmed_delivery_date',
                'total_ex_vat',
                'total_incl_vat',
                'is_unusual',
                'requires_gm_approval',
            ]);
        });
    }
};
