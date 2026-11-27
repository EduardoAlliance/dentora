<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The central whatsapp_accounts table was missing `display_name`, which the
     * UpsertWhatsAppAccountRequest validates. Add it so account inserts succeed.
     */
    public function up(): void
    {
        Schema::connection('central')->table('whatsapp_accounts', function (Blueprint $table) {
            $table->string('display_name')->nullable()->after('phone_number_id');
        });
    }

    public function down(): void
    {
        Schema::connection('central')->table('whatsapp_accounts', function (Blueprint $table) {
            $table->dropColumn('display_name');
        });
    }
};
