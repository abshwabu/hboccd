<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table): void {
            $table->id();
            $table->string('employee_no', 64)->unique();
            $table->foreignId('branch_id')->constrained('branches');
            $table->string('full_name', 160);
            $table->string('position', 120);
            $table->string('department', 120);
            $table->date('hire_date');
            $table->string('contract_type', 40)->default('permanent');
            $table->string('status', 24)->default('active'); // active | on_leave | terminated
            $table->timestamp('terminated_at')->nullable();
            $table->foreignId('user_id')->nullable()->unique()->constrained('users');
            $table->string('phone', 40)->nullable();
            $table->text('address')->nullable();
            $table->string('emergency_contact_name', 120)->nullable();
            $table->string('emergency_contact_phone', 40)->nullable();
            $table->string('bank_account_ref', 120)->nullable();
            $table->string('id_number', 80)->nullable();
            $table->string('pension_no', 80)->nullable();
            $table->decimal('base_salary', 18, 2)->default(0);
            $table->timestamps();

            $table->index(['branch_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employees');
    }
};
