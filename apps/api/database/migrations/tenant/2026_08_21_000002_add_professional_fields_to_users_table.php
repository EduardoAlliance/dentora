<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Dentist professional fields, printed on informative invoices
     * (cédula profesional + especialidad). Informative only — no SAT use.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('professional_license')->nullable()->after('phone');
            $table->string('specialty')->nullable()->after('professional_license');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['professional_license', 'specialty']);
        });
    }
};
