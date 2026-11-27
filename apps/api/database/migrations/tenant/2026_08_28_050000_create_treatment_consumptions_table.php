<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tenant table: materiales consumidos al ejecutar un tratamiento.
     * Snapshot de unidad/costo para trazabilidad aunque el artículo cambie.
     */
    public function up(): void
    {
        Schema::create('treatment_consumptions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('treatment_id');
            $table->uuid('inventory_item_id');
            $table->integer('quantity');
            $table->string('unit')->nullable();
            $table->decimal('unit_cost_mxn', 10, 2)->default(0);
            $table->uuid('branch_id')->nullable();
            $table->timestamps();

            $table->foreign('treatment_id')->references('id')->on('treatments')
                ->onDelete('cascade');
            $table->foreign('inventory_item_id')->references('id')->on('inventory_items')
                ->onDelete('cascade');
            $table->foreign('branch_id')->references('id')->on('branches')
                ->onDelete('set null');

            $table->index(['treatment_id']);
            $table->index(['inventory_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('treatment_consumptions');
    }
};
