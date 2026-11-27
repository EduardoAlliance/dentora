<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Embedded Signup (PASO 22 / V2): each tenant connects its own WhatsApp Business
     * Account. Store the per-account access token (encrypted) and WABA id so the
     * driver sends from the clinic's own number. Null values fall back to the global
     * META_CLOUD_* config (shared-WABA mode kept as fallback).
     */
    public function up(): void
    {
        Schema::connection('central')->table('whatsapp_accounts', function (Blueprint $table) {
            $table->text('access_token')->nullable()->after('phone_number_id');
            $table->string('waba_id')->nullable()->after('access_token');
        });
    }

    public function down(): void
    {
        Schema::connection('central')->table('whatsapp_accounts', function (Blueprint $table) {
            $table->dropColumn(['access_token', 'waba_id']);
        });
    }
};
