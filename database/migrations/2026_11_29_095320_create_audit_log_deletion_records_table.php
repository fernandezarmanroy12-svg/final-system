<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_log_deletion_records', function (Blueprint $table): void {
            $table->id();
            $table->bigInteger('audit_log_id')->unique();
            $table->unsignedBigInteger('deleted_by_user_id')->nullable();
            $table->string('deleted_by_username', 100);
            $table->string('reason', 1000);
            $table->string('target_event_type', 50);
            $table->string('target_actor_username', 100)->nullable();
            $table->timestamp('target_created_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('deleted_at')->useCurrent();
            $table->index('deleted_at');
        });

        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        DB::unprepared('DROP TRIGGER IF EXISTS `trg_audit_logs_no_delete`');
        DB::unprepared("CREATE TRIGGER `trg_audit_logs_no_delete`
            BEFORE DELETE ON `audit_logs`
            FOR EACH ROW
            BEGIN
                IF NOT EXISTS (
                    SELECT 1
                    FROM `audit_log_deletion_records`
                    WHERE `audit_log_id` = OLD.`id`
                ) THEN
                    SIGNAL SQLSTATE '45000'
                    SET MESSAGE_TEXT = 'Security Policy Violation: Audit log deletion requires a permanent deletion record.';
                END IF;
            END");

        DB::unprepared("CREATE TRIGGER `trg_audit_log_deletion_records_no_update`
            BEFORE UPDATE ON `audit_log_deletion_records`
            FOR EACH ROW
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Security Policy Violation: Audit log deletion records are immutable.'");

        DB::unprepared("CREATE TRIGGER `trg_audit_log_deletion_records_no_delete`
            BEFORE DELETE ON `audit_log_deletion_records`
            FOR EACH ROW
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Security Policy Violation: Audit log deletion records are immutable.'");
    }

    public function down(): void
    {
        if (Schema::hasTable('audit_log_deletion_records')
            && DB::table('audit_log_deletion_records')->exists()) {
            throw new RuntimeException('Audit log deletion records exist; this migration cannot be rolled back without losing permanent evidence.');
        }

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS `trg_audit_log_deletion_records_no_update`');
            DB::unprepared('DROP TRIGGER IF EXISTS `trg_audit_log_deletion_records_no_delete`');
            DB::unprepared('DROP TRIGGER IF EXISTS `trg_audit_logs_no_delete`');
            DB::unprepared("CREATE TRIGGER `trg_audit_logs_no_delete`
                BEFORE DELETE ON `audit_logs`
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                    SET MESSAGE_TEXT = 'Security Policy Violation: Audit log entries are immutable and cannot be deleted.';
                END");
        }

        Schema::dropIfExists('audit_log_deletion_records');
    }
};
