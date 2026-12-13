<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('username', 64)->nullable()->unique()->after('name');
            $table->string('phone', 32)->nullable()->unique()->after('username');
            $table->boolean('is_active')->default(true)->after('password');
            $table->timestamp('last_login_at')->nullable()->after('is_active');
            $table->unsignedBigInteger('employee_id')->nullable()->index()->after('last_login_at');
            $table->unsignedSmallInteger('failed_login_attempts')->default(0)->after('employee_id');
            $table->timestamp('locked_until')->nullable()->after('failed_login_attempts');
            $table->text('two_factor_secret')->nullable()->after('locked_until');
            $table->timestamp('two_factor_confirmed_at')->nullable()->after('two_factor_secret');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn([
                'username',
                'phone',
                'is_active',
                'last_login_at',
                'employee_id',
                'failed_login_attempts',
                'locked_until',
                'two_factor_secret',
                'two_factor_confirmed_at',
            ]);
        });
    }
};
