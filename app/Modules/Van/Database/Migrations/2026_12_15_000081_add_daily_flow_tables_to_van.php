<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trip_transfers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('trip_id')->constrained('trips')->cascadeOnDelete();
            $table->string('transfer_type', 30); // van_topup | midday_return | backup_van_transfer
            $table->foreignId('target_trip_id')->nullable()->constrained('trips');
            $table->unsignedBigInteger('stock_transfer_id')->nullable();
            $table->json('lines');
            $table->foreignId('issued_by')->constrained('users');
            $table->timestamp('received_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'trip_id', 'transfer_type'], 'trip_transfers_branch_trip_type_idx');
        });

        Schema::create('trip_bank_deposits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('trip_id')->constrained('trips')->cascadeOnDelete();
            $table->foreignId('bank_account_id')->constrained('bank_accounts');
            $table->string('transaction_ref', 100);
            $table->decimal('amount', 18, 2);
            $table->timestamp('deposited_at');
            $table->foreignId('recorded_by')->constrained('users');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'trip_id'], 'trip_bank_deposits_branch_trip_idx');
        });

        Schema::create('trip_field_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('trip_id')->constrained('trips')->cascadeOnDelete();
            $table->string('note_type', 30); // price_dispute | lost_sale | outlet_visit
            $table->foreignId('customer_id')->nullable()->constrained('customers');
            $table->foreignId('product_id')->nullable()->constrained('products');
            $table->integer('qty_lost_cases')->nullable();
            $table->text('notes');
            $table->foreignId('recorded_by')->constrained('users');
            $table->timestamp('recorded_at');
            $table->timestamps();

            $table->index(['branch_id', 'trip_id', 'note_type'], 'trip_field_notes_branch_trip_type_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_field_notes');
        Schema::dropIfExists('trip_bank_deposits');
        Schema::dropIfExists('trip_transfers');
    }
};
