<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tenant table: messaging conversations (WhatsApp). The bot drives the flow
     * until a human takes over (state=human). Links to a patient when matched.
     */
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('channel')->default('whatsapp');
            $table->string('external_contact_id')->nullable();
            $table->string('contact_phone')->index();
            $table->uuid('patient_id')->nullable();
            $table->string('state')->default('bot'); // bot / human / archived
            $table->json('context')->nullable(); // { flow, step, temp_data }
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('patient_id')->references('id')->on('patients')
                ->onUpdate('cascade')->onDelete('set null');
            $table->index(['state', 'channel']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversations');
    }
};
