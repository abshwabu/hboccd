<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 60)->unique();
            $table->string('name', 200);
            $table->string('type', 20)->default('other'); // bottler | plant | other
            $table->string('contact', 255)->nullable();
            $table->string('terms', 120)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('archived_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('supplier_plants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();
            $table->string('code', 60);
            $table->string('name', 200);
            $table->string('location', 200)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['supplier_id', 'code']);
        });

        Schema::create('banks', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 160)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('bank_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('bank_id')->constrained('banks')->cascadeOnDelete();
            $table->string('account_name', 200);
            $table->string('account_no', 80);
            $table->string('type', 20)->default('collection'); // company | collection
            $table->boolean('is_active')->default(true);
            $table->timestamp('archived_at')->nullable()->index();
            $table->timestamps();

            $table->unique(['branch_id', 'bank_id', 'account_no']);
        });

        Schema::create('routes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->string('code', 60);
            $table->string('name', 160);
            $table->boolean('is_active')->default(true);
            $table->timestamp('archived_at')->nullable()->index();
            $table->timestamps();

            $table->unique(['branch_id', 'code']);
        });

        Schema::create('outlets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('route_id')->constrained('routes')->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('code', 60);
            $table->string('name', 200);
            $table->text('address')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['branch_id', 'code']);
        });

        Schema::create('reason_codes', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 30); // stock_count | short_pick | adjustment | loss
            $table->string('code', 30);
            $table->string('label', 200);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['type', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reason_codes');
        Schema::dropIfExists('outlets');
        Schema::dropIfExists('routes');
        Schema::dropIfExists('bank_accounts');
        Schema::dropIfExists('banks');
        Schema::dropIfExists('supplier_plants');
        Schema::dropIfExists('suppliers');
    }
};
