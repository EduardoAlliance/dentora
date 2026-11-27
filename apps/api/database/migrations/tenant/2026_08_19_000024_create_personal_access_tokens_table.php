<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Monaco: tabla de tokens de acceso personal de Sanctum (modo bearer).
     *
     * `tokenable` (morph) usa UUIDs porque users.id es UUID; por eso NO se usa
     * la migración por defecto de Sanctum (morphs() crea tokenable_id bigint).
     * `id` es auto-increment (el modelo por defecto de Sanctum asume $incrementing).
     */
    public function up(): void
    {
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->uuidMorphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_access_tokens');
    }
};