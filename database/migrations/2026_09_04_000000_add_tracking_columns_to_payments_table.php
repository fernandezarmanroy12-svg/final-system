<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            if (!Schema::hasColumn('payments', 'payment_id_code')) {
                $table->string('payment_id_code', 50)->nullable()->after('id');
            }
            if (!Schema::hasColumn('payments', 'due_date')) {
                $table->date('due_date')->nullable()->after('payment_date');
            }
            if (!Schema::hasColumn('payments', 'reference_no')) {
                $table->string('reference_no', 100)->nullable()->after('payment_mode');
            }
            if (!Schema::hasColumn('payments', 'receipt_path')) {
                $table->string('receipt_path', 255)->nullable()->after('notes');
            }
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn(['payment_id_code', 'due_date', 'reference_no', 'receipt_path']);
        });
    }
};
