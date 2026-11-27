<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tenant table: procedures. Optional mapping from a performed procedure to
     * the resulting tooth status on the odontogram (e.g. filling -> filling,
     * crown placement -> crown, extraction -> absent).
     */
    public function up(): void
    {
        Schema::table('procedures', function (Blueprint $table) {
            $table->string('tooth_status_result')->nullable()->after('category');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('procedures', function (Blueprint $table) {
            $table->dropColumn('tooth_status_result');
        });
    }
};
