<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('payment_method_details', 100)->nullable()->after('payment_method');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `payments` MODIFY `payment_method` ENUM('cash', 'gcash', 'other') NOT NULL");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('payments')->where('payment_method', 'other')->exists()) {
            throw new RuntimeException('Cannot remove the other payment method while payment records use it.');
        }

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `payments` MODIFY `payment_method` ENUM('cash', 'gcash') NOT NULL");
        }

        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn('payment_method_details');
        });
    }
};
