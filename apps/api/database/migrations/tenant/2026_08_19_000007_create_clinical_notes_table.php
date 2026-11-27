<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Tenant table: SOAP clinical notes. Signed notes are immutable (NOM-004-SSA3-2012).
     * diagnosis JSON: [{"code":"K02.1","label":"Caries de dentina","is_primary":true}]
     * procedures_done JSON: [{"name":"Resina diente 11","date":"2026-08-19","tooth":"11"}]
     * prescriptions JSON: [{"medication":"Amoxicilina","dose":"500mg","frequency":"cada 8h","days":7}]
     * attachments JSON: [{"path":"...","name":"radiografia.jpg","type":"image/jpeg"}]
     */
    public function up(): void
    {
        Schema::create('clinical_notes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('patient_id');
            $table->uuid('appointment_id')->nullable();
            $table->uuid('dentist_id');
            $table->uuid('template_id')->nullable();
            $table->text('subject');
            $table->text('objective')->nullable();
            $table->text('assessment')->nullable();
            $table->text('plan')->nullable();
            $table->json('diagnosis')->nullable();
            $table->json('procedures_done')->nullable();
            $table->json('prescriptions')->nullable();
            $table->json('attachments')->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->uuid('signed_by')->nullable();
            $table->boolean('is_locked')->default(false);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('patient_id')->references('id')->on('patients')
                ->onUpdate('cascade')->onDelete('cascade');
            $table->foreign('appointment_id')->references('id')->on('appointments')
                ->onUpdate('cascade')->onDelete('set null');
            $table->foreign('dentist_id')->references('id')->on('users')
                ->onUpdate('cascade')->onDelete('restrict');
            $table->foreign('signed_by')->references('id')->on('users')
                ->onUpdate('cascade')->onDelete('set null');

            $table->index(['patient_id', 'created_at']);
            $table->index(['dentist_id', 'created_at']);
            $table->index('is_locked');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('clinical_notes');
    }
};