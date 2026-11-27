<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The `audits` table was first created by an earlier version of
     * 2026_08_28_023250_create_audits_table.php with integer auditable_id/user_id,
     * and that migration is already recorded per tenant, so it never re-ran after
     * the columns were switched to UUID. This migration converts the columns in
     * place so the audit driver works with UUID model keys.
     */
    public function up(): void
    {
        $connection = config('audit.drivers.database.connection', config('database.default'));
        $table = config('audit.drivers.database.table', 'audits');

        if (! Schema::connection($connection)->hasTable($table)) {
            return;
        }

        DB::connection($connection)->statement(
            "ALTER TABLE `{$table}` MODIFY COLUMN `auditable_id` CHAR(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL"
        );

        DB::connection($connection)->statement(
            "ALTER TABLE `{$table}` MODIFY COLUMN `user_id` CHAR(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL"
        );
    }

    public function down(): void
    {
        $connection = config('audit.drivers.database.connection', config('database.default'));
        $table = config('audit.drivers.database.table', 'audits');

        if (! Schema::connection($connection)->hasTable($table)) {
            return;
        }

        DB::connection($connection)->statement(
            "ALTER TABLE `{$table}` MODIFY COLUMN `auditable_id` BIGINT UNSIGNED NULL"
        );

        DB::connection($connection)->statement(
            "ALTER TABLE `{$table}` MODIFY COLUMN `user_id` BIGINT UNSIGNED NULL"
        );
    }
};
