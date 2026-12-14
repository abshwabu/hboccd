<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('empties_ledger', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->string('party_type', 24); // customer | bottler | van | warehouse
            $table->unsignedBigInteger('party_id')->nullable();
            $table->foreignId('returnable_item_id')->constrained('returnable_items')->restrictOnDelete();
            $table->string('condition', 24)->default('good'); // good | damaged | foreign | broken
            $table->bigInteger('qty_delta');
            $table->decimal('value_delta', 18, 2)->default('0.00');
            $table->string('document_type', 120);
            $table->unsignedBigInteger('document_id');
            $table->string('document_no', 64)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->timestamp('posted_at');
            $table->text('notes')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['branch_id', 'party_type', 'party_id', 'returnable_item_id'], 'empties_ledger_party_item_idx');
            $table->index(['branch_id', 'returnable_item_id', 'condition'], 'empties_ledger_item_cond_idx');
            $table->index(['document_type', 'document_id'], 'empties_ledger_doc_idx');
        });

        Schema::create('empties_stock', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('returnable_item_id')->constrained('returnable_items')->restrictOnDelete();
            $table->string('condition', 24)->default('good');
            $table->foreignId('location_id')->nullable()->constrained('locations');
            $table->bigInteger('qty')->default(0);
            $table->timestamps();

            $table->index(['branch_id', 'returnable_item_id', 'condition'], 'empties_stock_lookup_idx');
        });

        $driver = DB::getDriverName();

        if ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER empties_ledger_prevent_update
                BEFORE UPDATE ON empties_ledger
                BEGIN
                    SELECT RAISE(ABORT, 'empties_ledger is append-only; UPDATE is forbidden.');
                END;
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER empties_ledger_prevent_delete
                BEFORE DELETE ON empties_ledger
                BEGIN
                    SELECT RAISE(ABORT, 'empties_ledger is append-only; DELETE is forbidden.');
                END;
            SQL);
        } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER empties_ledger_prevent_update
                BEFORE UPDATE ON empties_ledger
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'empties_ledger is append-only; UPDATE is forbidden.';
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER empties_ledger_prevent_delete
                BEFORE DELETE ON empties_ledger
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'empties_ledger is append-only; DELETE is forbidden.';
                END
            SQL);
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS empties_ledger_prevent_update');
            DB::unprepared('DROP TRIGGER IF EXISTS empties_ledger_prevent_delete');
        } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS empties_ledger_prevent_update');
            DB::unprepared('DROP TRIGGER IF EXISTS empties_ledger_prevent_delete');
        }

        Schema::dropIfExists('empties_stock');
        Schema::dropIfExists('empties_ledger');
    }
};
