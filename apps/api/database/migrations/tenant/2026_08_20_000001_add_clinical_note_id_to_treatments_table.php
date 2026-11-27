<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Tenant table: link treatments to the clinical note they were recorded in.
     * Treatments are the single source of truth for performed procedures; the
     * draft note is auto-generated when a treatment is registered.
     */
    public function up(): void
    {
        Schema::table('treatments', function (Blueprint $table) {
            $table->uuid('clinical_note_id')->nullable()->after('appointment_id');

            $table->foreign('clinical_note_id')->references('id')->on('clinical_notes')
                ->onUpdate('cascade')->onDelete('set null');

            $table->index('clinical_note_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('treatments', function (Blueprint $table) {
            $table->dropForeign(['clinical_note_id']);
            $table->dropIndex(['clinical_note_id']);
            $table->dropColumn('clinical_note_id');
        });
    }
};