<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tenant table: raw inbound messages from WhatsApp/SMS providers.
     * The webhook stores the raw payload here and dispatches a job to process it.
     * external_message_id is unique for idempotency.
     */
    public function up(): void
    {
        Schema::create('incoming_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('channel'); // whatsapp / sms
            $table->string('external_message_id')->nullable()->unique();
            $table->string('from_phone')->index();
            $table->string('profile_name')->nullable();
            $table->text('body');
            $table->json('payload')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->string('status')->default('received'); // received / processed / error
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index(['channel', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('incoming_messages');
    }
};
