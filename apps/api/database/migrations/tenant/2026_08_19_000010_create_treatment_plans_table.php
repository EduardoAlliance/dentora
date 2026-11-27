<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Tenant table: treatment plans (presupuestos). A plan groups proposed procedures.
     */
    public function up(): void
    {
        Schema::create('treatment_plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('patient_id');
            $table->uuid('dentist_id')->nullable();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('status')->default('draft'); // draft / proposed / accepted / rejected / completed
            $table->string('currency')->default('MXN');
            $table->decimal('total_estimated_mxn', 10, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('patient_id')->references('id')->on('patients')
                ->onUpdate('cascade')->onDelete('cascade');
            $table->foreign('dentist_id')->references('id')->on('users')
                ->onUpdate('cascade')->onDelete('set null');

            $table->index(['patient_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('treatment_plans');
    }
};