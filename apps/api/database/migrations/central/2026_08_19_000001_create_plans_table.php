<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Central table: subscription plans offered by the SaaS.
     */
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('slug')->unique();
            $table->decimal('price_mxn', 10, 2)->default(0);
            $table->boolean('is_active')->default(true);
            // limits JSON structure:
            // {
            //   "max_branches": 1,
            //   "max_users": 5,
            //   "max_patients": 500,
            //   "features": ["patients", "appointments", "waiting_list"]
            // }
            $table->json('limits')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('plans');
    }
};