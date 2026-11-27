<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Tenant table: audit trail of every notification sent (successes and failures).
     * payload JSON: {"variables":{...},"provider_response":{...}}
     */
    public function up(): void
    {
        Schema::create('notification_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('recipient_type')->nullable(); // patient / user
            $table->uuid('recipient_id')->nullable();
            $table->string('channel'); // email / sms / whatsapp
            $table->uuid('template_id')->nullable();
            $table->string('recipient'); // email address or phone number
            $table->string('status')->default('pending'); // pending / sent / delivered / failed
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->string('error_message')->nullable();
            $table->string('provider_message_id')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->json('payload')->nullable();
            $table->timestamps();

            $table->foreign('template_id')->references('id')->on('notification_templates')
                ->onUpdate('cascade')->onDelete('set null');

            $table->index(['channel', 'status']);
            $table->index(['recipient_type', 'recipient_id']);
            $table->index('recipient');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notification_logs');
    }
};