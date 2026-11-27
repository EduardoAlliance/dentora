<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('treatment_batch_operations', function (Blueprint $table) {
            $table->uuid('actor_id');
            $table->uuid('operation_id');
            $table->char('fingerprint', 64);
            $table->json('result')->nullable();
            $table->timestamp('created_at');
            $table->primary(['actor_id', 'operation_id']);
        });

        Schema::table('treatment_consumptions', function (Blueprint $table) {
            $table->unsignedInteger('stock_used')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('treatment_consumptions', fn (Blueprint $table) => $table->dropColumn('stock_used'));
        Schema::dropIfExists('treatment_batch_operations');
    }
};
