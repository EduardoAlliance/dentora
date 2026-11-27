<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The per-tenant whatsapp_accounts table is replaced by a central one
     * (database/migrations/central). Drop the old tenant-scoped table.
     */
    public function up(): void
    {
        Schema::dropIfExists('whatsapp_accounts');
    }

    public function down(): void
    {
        // Re-creating the legacy table is out of scope; kept as no-op for safety.
    }
};
