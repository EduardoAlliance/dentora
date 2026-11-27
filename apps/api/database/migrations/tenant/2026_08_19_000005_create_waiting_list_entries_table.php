<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Tenant table: waiting room queue entries.
     * Priority order: urgent > pregnancy > disability > normal.
     */
    public function up(): void
    {
        Schema::create('waiting_list_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('patient_id');
            $table->uuid('appointment_id')->nullable();
            $table->uuid('dentist_id')->nullable();
            $table->uuid('branch_id')->nullable();
            $table->string('status')->default('waiting'); // waiting / in_chair / in_xray / in_checkout / completed / no_show
            $table->string('priority')->default('normal'); // normal / urgent / pregnant / disability
            $table->unsignedInteger('position')->nullable();
            $table->unsignedInteger('estimated_wait_minutes')->default(0);
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamp('called_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('patient_id')->references('id')->on('patients')
                ->onUpdate('cascade')->onDelete('cascade');
            $table->foreign('appointment_id')->references('id')->on('appointments')
                ->onUpdate('cascade')->onDelete('set null');
            $table->foreign('dentist_id')->references('id')->on('users')
                ->onUpdate('cascade')->onDelete('set null');
            $table->foreign('branch_id')->references('id')->on('branches')
                ->onUpdate('cascade')->onDelete('set null');

            $table->index(['branch_id', 'status', 'position']);
            $table->index('priority');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('waiting_list_entries');
    }
};