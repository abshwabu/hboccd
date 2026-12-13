<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->string('code', 60);
            $table->string('name', 200);
            $table->string('type', 30)->default('account'); // account | other_party
            $table->string('id_number', 80)->nullable();
            $table->string('license_no', 100)->nullable();
            $table->string('phone', 40)->nullable();
            $table->text('address')->nullable();
            $table->unsignedBigInteger('route_id')->nullable()->index();
            $table->string('status', 20)->default('pending'); // pending | active | blocked | closed
            $table->foreignId('price_tier_id')->nullable()->constrained('price_lists')->nullOnDelete();
            $table->decimal('credit_limit', 18, 2)->default('0.00');
            $table->unsignedInteger('terms_days')->default(0);
            $table->timestamp('credit_blocked_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('archived_at')->nullable()->index();
            $table->timestamps();

            $table->unique(['branch_id', 'code']);
            $table->index(['branch_id', 'status']);
        });

        Schema::create('customer_vehicles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->string('plate', 40);
            $table->timestamps();

            $table->unique(['customer_id', 'plate']);
        });

        Schema::create('authorised_collectors', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('id_number', 80);
            $table->string('phone', 40)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['customer_id', 'is_active']);
        });

        Schema::create('customer_term_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->decimal('credit_limit', 18, 2)->default('0.00');
            $table->unsignedInteger('terms_days')->default(0);
            $table->foreignId('price_tier_id')->nullable()->constrained('price_lists')->nullOnDelete();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->string('status', 20)->default('pending'); // pending | approved | rejected
            $table->foreignId('proposed_by')->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamp('approved_at')->nullable();
            $table->text('reason')->nullable();
            $table->timestamps();

            $table->index(['customer_id', 'status', 'effective_from']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_term_changes');
        Schema::dropIfExists('authorised_collectors');
        Schema::dropIfExists('customer_vehicles');
        Schema::dropIfExists('customers');
    }
};
