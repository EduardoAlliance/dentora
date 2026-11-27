<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Tenant table: treatments (procedures actually performed). Linked to a plan
     * and/or a clinical note, and used to generate invoices.
     */
    public function up(): void
    {
        Schema::create('treatments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('patient_id');
            $table->uuid('dentist_id')->nullable();
            $table->uuid('treatment_plan_id')->nullable();
            $table->uuid('procedure_id')->nullable();
            $table->uuid('appointment_id')->nullable();
            $table->string('tooth_number', 2)->nullable(); // FDI notation
            $table->string('surface')->nullable(); // mesial/distal/buccal/lingual/occlusal/incisal
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('status')->default('planned'); // planned / in_progress / completed / cancelled
            $table->decimal('price_mxn', 10, 2)->default(0);
            $table->date('performed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('patient_id')->references('id')->on('patients')
                ->onUpdate('cascade')->onDelete('cascade');
            $table->foreign('dentist_id')->references('id')->on('users')
                ->onUpdate('cascade')->onDelete('set null');
            $table->foreign('treatment_plan_id')->references('id')->on('treatment_plans')
                ->onUpdate('cascade')->onDelete('cascade');
            $table->foreign('procedure_id')->references('id')->on('procedures')
                ->onUpdate('cascade')->onDelete('set null');
            $table->foreign('appointment_id')->references('id')->on('appointments')
                ->onUpdate('cascade')->onDelete('set null');

            $table->index(['patient_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('treatments');
    }
};