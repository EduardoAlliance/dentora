<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * patients.curp pierde su UNIQUE constraint: con soft deletes activos,
     * un CURP de un paciente eliminado bloquearía recrear el mismo folio.
     * La unicidad se valida a nivel de aplicación ignorando registros borrados.
     */
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->dropUnique(['curp']);
        });

        Schema::table('patients', function (Blueprint $table) {
            $table->index(['curp']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->dropIndex(['curp']);
        });

        Schema::table('patients', function (Blueprint $table) {
            $table->unique('curp');
        });
    }
};