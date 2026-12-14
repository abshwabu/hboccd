<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->string('payment_no', 60)->unique();
            $table->foreignId('supplier_id')->constrained('suppliers');
            $table->foreignId('supplier_invoice_id')->constrained('supplier_invoices');
            $table->string('method', 20); // cash | bank | cheque
            $table->foreignId('bank_account_id')->nullable()->constrained('bank_accounts')->nullOnDelete();
            $table->string('transaction_ref', 120)->nullable();
            $table->decimal('amount_paid', 18, 2);
            $table->decimal('withholding_amount', 18, 2)->default('0.00');
            $table->string('status', 20)->default('created'); // created | approved | paid
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'status']);
        });

        Schema::create('supplier_ledger', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('supplier_id')->constrained('suppliers');
            $table->string('entry_type', 30); // invoice | credit_note | payment | withholding
            $table->date('entry_date');
            $table->decimal('debit', 18, 2)->default('0.00');
            $table->decimal('credit', 18, 2)->default('0.00');
            $table->string('reference_type', 160);
            $table->unsignedBigInteger('reference_id');
            $table->string('reference_no', 80);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('notes', 255)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['branch_id', 'supplier_id', 'entry_date'], 'supplier_ledger_lookup_idx');
        });

        $driver = DB::connection()->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER supplier_ledger_prevent_update
                BEFORE UPDATE ON supplier_ledger
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'supplier_ledger is append-only; UPDATE is prohibited.';
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER supplier_ledger_prevent_delete
                BEFORE DELETE ON supplier_ledger
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'supplier_ledger is append-only; DELETE is prohibited.';
                END
            SQL);
        } elseif ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER supplier_ledger_prevent_update
                BEFORE UPDATE ON supplier_ledger
                BEGIN
                    SELECT RAISE(ABORT, 'supplier_ledger is append-only; UPDATE is prohibited.');
                END;
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER supplier_ledger_prevent_delete
                BEFORE DELETE ON supplier_ledger
                BEGIN
                    SELECT RAISE(ABORT, 'supplier_ledger is append-only; DELETE is prohibited.');
                END;
            SQL);
        }
    }

    public function down(): void
    {
        $driver = DB::connection()->getDriverName();
        if (in_array($driver, ['mysql', 'mariadb', 'sqlite'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS supplier_ledger_prevent_update');
            DB::unprepared('DROP TRIGGER IF EXISTS supplier_ledger_prevent_delete');
        }

        Schema::dropIfExists('supplier_ledger');
        Schema::dropIfExists('supplier_payments');
    }
};
