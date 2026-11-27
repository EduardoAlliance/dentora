<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Central table: SaaS packages (billing plans) for clinics.
     */
    public function up(): void
    {
        Schema::create('packages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('slug')->unique();           // 'basic', 'premium', 'enterprise'
            $table->string('name');                      // 'Básico', 'Premium', 'Enterprise'
            $table->decimal('price', 10, 2);             // monthly price in MXN
            $table->unsignedInteger('max_clinics')->default(1);
            $table->unsignedInteger('max_users')->default(50);
            $table->json('features')->nullable();        // array of feature strings
            $table->string('color')->default('primary'); // UI color: primary, warning, success, etc.
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('packages');
    }
};