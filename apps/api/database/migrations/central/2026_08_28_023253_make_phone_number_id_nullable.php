<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * phone_number_id is resolved later by the connect() flow (from WABA), so the
     * column must allow NULL on insert. The original central migration declared it
     * NOT NULL, breaking account creation.
     */
    public function up(): void
    {
        if (! Schema::connection('central')->hasColumn('whatsapp_accounts', 'phone_number_id')) {
            return;
        }

        DB::connection('central')->statement(
            'ALTER TABLE whatsapp_accounts MODIFY phone_number_id VARCHAR(255) NULL'
        );
    }

    public function down(): void
    {
        if (! Schema::connection('central')->hasColumn('whatsapp_accounts', 'phone_number_id')) {
            return;
        }

        DB::connection('central')->statement(
            'ALTER TABLE whatsapp_accounts MODIFY phone_number_id VARCHAR(255) NOT NULL'
        );
    }
};
