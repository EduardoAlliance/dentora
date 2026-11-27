<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Enlaza un usuario de portal (rol `patient`) con su expediente (`patients`).
 * Permite que el portal consuma únicamente los datos de su propio paciente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->uuid('patient_id')->nullable()->after('branch_id');
            $table->foreign('patient_id')
                ->references('id')
                ->on('patients')
                ->nullOnDelete();
            $table->index('patient_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['patient_id']);
            $table->dropIndex(['patient_id']);
            $table->dropColumn('patient_id');
        });
    }
};
