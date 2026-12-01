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
        $hasDuplicateReferences = DB::table('payments')
            ->whereNotNull('reference_no')
            ->whereRaw("TRIM(reference_no) <> ''")
            ->groupByRaw('LOWER(TRIM(reference_no))')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasDuplicateReferences) {
            throw new RuntimeException('Normalize and resolve duplicate payment reference numbers before migrating.');
        }

        DB::table('payments')
            ->whereNotNull('reference_no')
            ->whereRaw("TRIM(reference_no) = ''")
            ->update(['reference_no' => null]);

        Schema::table('payments', function (Blueprint $table) {
            $table->unique('reference_no', 'payments_reference_no_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique('payments_reference_no_unique');
        });
    }
};
