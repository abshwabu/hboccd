<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('count_lines', function (Blueprint $table): void {
            $table->unsignedBigInteger('product_id')->nullable()->change();
            $table->foreignId('returnable_item_id')->nullable()->after('product_id')->constrained('returnable_items');
        });

        Schema::table('adjustment_request_lines', function (Blueprint $table): void {
            $table->unsignedBigInteger('product_id')->nullable()->change();
            $table->unsignedBigInteger('batch_id')->nullable()->change();
            $table->unsignedBigInteger('location_id')->nullable()->change();
            $table->foreignId('returnable_item_id')->nullable()->after('product_id')->constrained('returnable_items');
        });
    }

    public function down(): void
    {
        Schema::table('adjustment_request_lines', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('returnable_item_id');
        });

        Schema::table('count_lines', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('returnable_item_id');
        });
    }
};
