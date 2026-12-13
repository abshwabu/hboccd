<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120)->unique();
            $table->string('type', 32); // full_goods | empty_goods | returnable_item
            $table->timestamps();
        });

        Schema::create('excise_classes', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 32)->unique(); // SOFT_DRINK | CARBONATED_WATER | NONE
            $table->string('name', 120);
            $table->timestamps();
        });

        Schema::create('excise_class_rates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('class_id')->constrained('excise_classes')->cascadeOnDelete();
            $table->decimal('rate_pct', 8, 4);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->timestamps();

            $table->index(['class_id', 'effective_from', 'effective_to'], 'excise_rates_lookup_idx');
        });

        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name', 160);
            $table->string('brand', 80);
            $table->foreignId('category_id')->constrained('product_categories')->restrictOnDelete();
            $table->string('pack_size', 64);
            $table->unsignedInteger('units_per_case');
            $table->string('uom', 16)->default('case'); // case | pack
            $table->decimal('weight_kg', 10, 3)->nullable();
            $table->boolean('is_returnable')->default(false);
            $table->foreignId('excise_class_id')->constrained('excise_classes')->restrictOnDelete();
            $table->unsignedInteger('shelf_life_days');
            $table->unsignedInteger('min_remaining_shelf_life_days')->default(0);
            $table->string('status', 16)->default('active'); // active | inactive
            $table->string('barcode', 64)->nullable()->unique();
            $table->timestamps();

            $table->index(['status', 'is_returnable']);
        });

        Schema::create('product_branch_levels', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->unsignedInteger('min_level_units')->default(0);
            $table->unsignedInteger('max_level_units')->default(0);
            $table->timestamps();

            $table->unique(['product_id', 'branch_id']);
        });

        Schema::create('price_components', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->decimal('bottler_unit_price', 18, 4);
            $table->decimal('service_charge_per_case', 18, 2)->default('0.00');
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->foreignId('proposed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['product_id', 'effective_from', 'effective_to'], 'price_components_lookup_idx');
        });

        Schema::create('returnable_items', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name', 160);
            $table->string('type', 16); // bottle | crate | pallet
            $table->timestamps();
        });

        Schema::create('returnable_deposits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('returnable_item_id')->constrained('returnable_items')->cascadeOnDelete();
            $table->decimal('deposit_amount', 18, 2);
            $table->string('vat_treatment', 16)->default('none'); // inclusive | exclusive | none
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->timestamps();

            $table->index(['returnable_item_id', 'effective_from', 'effective_to'], 'returnable_deposits_lookup_idx');
        });

        Schema::create('returnable_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('returnable_item_id')->constrained('returnable_items')->restrictOnDelete();
            $table->unsignedInteger('qty_per_case');
            $table->foreignId('empty_case_product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->timestamps();

            $table->unique(['product_id', 'returnable_item_id']);
        });

        Schema::create('price_lists', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120)->unique();
            $table->string('channel', 16); // standard | van | tier
            $table->string('tier_code', 32)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['channel', 'tier_code', 'is_active']);
        });

        Schema::create('price_list_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('price_list_id')->constrained('price_lists')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->unsignedInteger('min_qty_cases')->default(1);
            $table->decimal('price_pre_vat', 18, 4);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->foreignId('proposed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['price_list_id', 'product_id', 'effective_from', 'effective_to'], 'price_list_items_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_list_items');
        Schema::dropIfExists('price_lists');
        Schema::dropIfExists('returnable_links');
        Schema::dropIfExists('returnable_deposits');
        Schema::dropIfExists('returnable_items');
        Schema::dropIfExists('price_components');
        Schema::dropIfExists('product_branch_levels');
        Schema::dropIfExists('products');
        Schema::dropIfExists('excise_class_rates');
        Schema::dropIfExists('excise_classes');
        Schema::dropIfExists('product_categories');
    }
};
