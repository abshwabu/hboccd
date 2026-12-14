<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('destruction_certificates', function (Blueprint $table): void {
            $table->id();
            $table->string('cert_no', 32)->unique();
            $table->foreignId('branch_id')->constrained('branches');
            $table->string('reason', 24); // expired | damaged | recalled
            $table->json('lines');
            $table->foreignId('witness1_id')->nullable()->constrained('users');
            $table->foreignId('witness2_id')->nullable()->constrained('users');
            $table->timestamp('signed_at')->nullable();
            $table->string('status', 24)->default('draft'); // draft | signed | posted
            $table->timestamp('posted_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'status']);
        });

        Schema::create('quarantine_cases', function (Blueprint $table): void {
            $table->id();
            $table->string('case_no', 32)->unique();
            $table->foreignId('branch_id')->constrained('branches');
            $table->string('source', 32); // grn | customer_return | count | van | other
            $table->foreignId('product_id')->constrained('products');
            $table->foreignId('batch_id')->constrained('batches');
            $table->unsignedBigInteger('qty_units');
            $table->foreignId('location_id')->constrained('locations');
            $table->string('status', 24)->default('open'); // open | decided | closed
            $table->string('decision', 24)->nullable(); // restock | claim | destroy
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('claim_id')->nullable()->constrained('claims');
            $table->foreignId('destruction_certificate_id')->nullable()->constrained('destruction_certificates');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quarantine_cases');
        Schema::dropIfExists('destruction_certificates');
    }
};
