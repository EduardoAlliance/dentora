<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Registro de ACCESO/lectura al expediente del paciente (trazabilidad).
     * Por tenant (DB separada), sin tenant_id.
     */
    public function up(): void
    {
        Schema::create('record_access_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('patient_id');
            $table->uuid('user_id')->nullable();
            $table->string('via'); // staff | portal
            $table->ipAddress('ip_address')->nullable();
            $table->timestamp('accessed_at')->useCurrent();
            $table->index(['patient_id', 'accessed_at']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('record_access_logs');
    }
};
