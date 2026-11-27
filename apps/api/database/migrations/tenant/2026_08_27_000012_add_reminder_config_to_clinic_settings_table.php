<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clinic_settings', function (Blueprint $table) {
            $table->json('reminder_offsets')->nullable()->comment('[minutos] ej. [1440,120]');
            $table->unsignedInteger('recall_days')->nullable()->default(180);
        });
    }

    public function down(): void
    {
        Schema::table('clinic_settings', function (Blueprint $table) {
            $table->dropColumn(['reminder_offsets', 'recall_days']);
        });
    }
};
