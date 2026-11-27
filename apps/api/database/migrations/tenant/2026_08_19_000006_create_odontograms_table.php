<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Tenant table: odontogram versions. Each version is an immutable snapshot.
     * data JSON structure:
     * {
     *   "teeth": { "11": { "surfaces": { "mesial": {"status":"healthy","treatment":null}, ... },
     *                      "global_status": "healthy", "notes": null } },
     *   "periodontal": { "pocket_depths": {"11": [3,2,3,2,3,2]}, "bleeding": {"11": [false,...]}, "mobility": {"11": 0} },
     *   "annotations": [{"x":100,"y":200,"text":"...","date":"2026-08-19"}],
     *   "metadata": {"notation":"FDI","dentition":"permanent","last_updated":"..."}
     * }
     */
    public function up(): void
    {
        Schema::create('odontograms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('patient_id');
            $table->unsignedInteger('version')->default(1);
            $table->uuid('created_by')->nullable();
            $table->json('data')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('patient_id')->references('id')->on('patients')
                ->onUpdate('cascade')->onDelete('cascade');
            $table->foreign('created_by')->references('id')->on('users')
                ->onUpdate('cascade')->onDelete('set null');

            $table->unique(['patient_id', 'version']);
            $table->index('patient_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('odontograms');
    }
};