<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Tenant table: patients. CURP is unique per tenant database (multi-DB isolation).
     * JSON columns structure:
     *   medical_conditions: {"conditions":[{"name":"Diabetes","since":"2020-01-01","notes":null}]}
     *   allergies:         {"allergies":[{"name":"Penicilina","severity":"high","reaction":null}]}
     *   medications:       {"medications":[{"name":"Metformina","dose":"500mg","frequency":"cada 12h"}]}
     *   tags:              ["vip","referido"]
     */
    public function up(): void
    {
        Schema::create('patients', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('branch_id')->nullable();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('email')->nullable();
            $table->string('phone', 15)->nullable();
            $table->string('curp', 18)->nullable()->unique();
            $table->string('rfc', 13)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('gender', 1)->nullable(); // M / F / X
            $table->string('address')->nullable();
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('postal_code', 5)->nullable();
            $table->string('occupation')->nullable();
            $table->string('emergency_contact_name')->nullable();
            $table->string('emergency_contact_phone', 15)->nullable();
            $table->json('medical_conditions')->nullable();
            $table->json('allergies')->nullable();
            $table->json('medications')->nullable();
            $table->text('notes')->nullable();
            $table->string('photo_path')->nullable();
            $table->json('tags')->nullable();
            $table->string('status')->default('active'); // active / inactive
            $table->date('last_visit_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('branch_id')->references('id')->on('branches')
                ->onUpdate('cascade')->onDelete('set null');

            $table->index('last_name');
            $table->index('first_name');
            $table->index('email');
            $table->index('phone');
            $table->index('status');
            $table->index(['first_name', 'last_name']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('patients');
    }
};