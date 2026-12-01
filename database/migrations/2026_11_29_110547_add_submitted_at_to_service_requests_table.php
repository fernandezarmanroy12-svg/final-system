<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('service_requests', 'submitted_at')) {
            Schema::table('service_requests', function (Blueprint $table): void {
                $table->dateTime('submitted_at')->nullable()->after('request_date');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('service_requests', 'submitted_at')) {
            Schema::table('service_requests', function (Blueprint $table): void {
                $table->dropColumn('submitted_at');
            });
        }
    }
};
