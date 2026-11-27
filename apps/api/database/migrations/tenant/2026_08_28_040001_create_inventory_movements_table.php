<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tenant table: bitácora de movimientos de inventario (trazabilidad).
     * type: initial | adjust_in | adjust_out | consumption | reversal.
     * quantity es con signo: positivo entrada/consumo, negativo salida/reversión.
     */
    public function up(): void
    {
        Schema::create('inventory_movements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('inventory_item_id');
            $table->uuid('branch_id')->nullable();
            $table->string('type');
            $table->integer('quantity');
            $table->integer('balance_after')->default(0);
            $table->uuid('user_id')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('inventory_item_id')->references('id')->on('inventory_items')
                ->onDelete('cascade');
            $table->foreign('branch_id')->references('id')->on('branches')
                ->onDelete('set null');
            $table->foreign('user_id')->references('id')->on('users')
                ->onDelete('set null');

            $table->index(['inventory_item_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_movements');
    }
};
