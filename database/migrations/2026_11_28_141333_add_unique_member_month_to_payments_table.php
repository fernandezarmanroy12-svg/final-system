<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $indexName = 'payments_user_id_month_covered_unique';

        if (Schema::hasIndex('payments', $indexName)) {
            return;
        }

        $hasDuplicateMonths = DB::table('payments')
            ->select('user_id', 'month_covered')
            ->groupBy('user_id', 'month_covered')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasDuplicateMonths) {
            throw new RuntimeException('Resolve duplicate member/month payment records before migrating.');
        }

        Schema::table('payments', function (Blueprint $table) use ($indexName): void {
            $table->unique(['user_id', 'month_covered'], $indexName);
        });
    }

    public function down(): void
    {
        $indexName = 'payments_user_id_month_covered_unique';

        if (Schema::hasIndex('payments', $indexName)) {
            Schema::table('payments', function (Blueprint $table) use ($indexName): void {
                $table->dropUnique($indexName);
            });
        }
    }
};
