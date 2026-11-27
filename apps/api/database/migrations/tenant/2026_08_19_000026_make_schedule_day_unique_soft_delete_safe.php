<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * schedules pierde UNIQUE (user_id, day_of_week): con soft deletes, borrar
     * un día del horario bloquea recrearlo. La unicidad se valida en la app
     * (Rule, ignorando deleted_at).
     */
    public function up(): void
    {
        Schema::table('schedules', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'day_of_week']);
        });

        Schema::table('schedules', function (Blueprint $table) {
            $table->index(['user_id', 'day_of_week']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('schedules', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'day_of_week']);
        });

        Schema::table('schedules', function (Blueprint $table) {
            $table->unique(['user_id', 'day_of_week']);
        });
    }
};