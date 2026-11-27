<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Central table: maps each tenant's WhatsApp number to its Meta phone_number_id.
     * A single shared Meta Cloud app (token in config/services.php meta.*) serves
     * every tenant; tenants only register their number (E.164) and the system
     * resolves phone_number_id automatically.
     */
    public function up(): void
    {
        Schema::create('whatsapp_accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('tenant_id');
            $table->uuid('branch_id')->nullable();
            $table->string('phone_number')->nullable();
            $table->string('phone_number_id')->unique();
            $table->string('status')->default('disconnected'); // connected / disconnected
            $table->text('last_error')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_accounts');
    }
};
