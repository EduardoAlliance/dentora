<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * notification_templates pierde UNIQUE (name, channel): soft deletes
     * bloquearían recrear la misma plantilla. Unicidad validada en la app.
     */
    public function up(): void
    {
        Schema::table('notification_templates', function (Blueprint $table) {
            $table->dropUnique(['name', 'channel']);
        });

        Schema::table('notification_templates', function (Blueprint $table) {
            $table->index(['name', 'channel']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('notification_templates', function (Blueprint $table) {
            $table->dropIndex(['name', 'channel']);
        });

        Schema::table('notification_templates', function (Blueprint $table) {
            $table->unique(['name', 'channel']);
        });
    }
};