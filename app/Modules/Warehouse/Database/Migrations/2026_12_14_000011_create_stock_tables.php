<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_balances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('product_id')->constrained('products');
            $table->foreignId('batch_id')->constrained('batches');
            $table->foreignId('location_id')->constrained('locations');
            $table->string('status', 20); // available | reserved | in_transit | quarantine | written_off
            $table->bigInteger('quantity_units')->default(0);
            $table->timestamps();

            $table->unique(
                ['branch_id', 'product_id', 'batch_id', 'location_id', 'status'],
                'stock_balances_unique_key',
            );
            $table->index(['branch_id', 'product_id', 'status'], 'stock_balances_lookup_idx');
        });

        Schema::create('stock_ledger', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('product_id')->constrained('products');
            $table->foreignId('batch_id')->constrained('batches');
            $table->foreignId('location_id')->constrained('locations');
            $table->string('status', 20);
            $table->bigInteger('qty_delta_units');
            $table->string('document_type', 160);
            $table->unsignedBigInteger('document_id');
            $table->string('document_no', 80);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at');
            $table->string('reason', 255)->nullable();
            $table->foreignId('reversal_of_id')->nullable()->constrained('stock_ledger');
            $table->timestamp('created_at')->nullable();

            $table->index(
                ['branch_id', 'product_id', 'batch_id', 'location_id', 'status'],
                'stock_ledger_key_idx',
            );
            $table->index(['document_type', 'document_id'], 'stock_ledger_doc_idx');
            $table->index(['branch_id', 'posted_at'], 'stock_ledger_posted_idx');
        });

        $driver = DB::connection()->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER stock_ledger_prevent_update
                BEFORE UPDATE ON stock_ledger
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'stock_ledger is append-only; UPDATE is prohibited.';
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER stock_ledger_prevent_delete
                BEFORE DELETE ON stock_ledger
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'stock_ledger is append-only; DELETE is prohibited.';
                END
            SQL);
        } elseif ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER stock_ledger_prevent_update
                BEFORE UPDATE ON stock_ledger
                BEGIN
                    SELECT RAISE(ABORT, 'stock_ledger is append-only; UPDATE is prohibited.');
                END;
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER stock_ledger_prevent_delete
                BEFORE DELETE ON stock_ledger
                BEGIN
                    SELECT RAISE(ABORT, 'stock_ledger is append-only; DELETE is prohibited.');
                END;
            SQL);
        }
    }

    public function down(): void
    {
        $driver = DB::connection()->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb', 'sqlite'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS stock_ledger_prevent_update');
            DB::unprepared('DROP TRIGGER IF EXISTS stock_ledger_prevent_delete');
        }

        Schema::dropIfExists('stock_ledger');
        Schema::dropIfExists('stock_balances');
    }
};
