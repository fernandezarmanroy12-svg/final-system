<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        DB::statement("ALTER TABLE `payments` MODIFY `status` ENUM('paid', 'pending', 'verified', 'rejected') NULL DEFAULT 'paid'");
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        if (DB::table('payments')->where('status', 'rejected')->exists()) {
            throw new RuntimeException('Rejected payments exist; resolve them before removing the rejected status.');
        }

        DB::statement("ALTER TABLE `payments` MODIFY `status` ENUM('paid', 'pending', 'verified') NULL DEFAULT 'paid'");
    }
};
