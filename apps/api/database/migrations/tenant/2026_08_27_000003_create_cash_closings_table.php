<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Tenant table: cash_closings. INFORMATIVE ONLY (no SAT / CFDI).
     * Snapshot diario de los pagos del día agrupados por método.
     * UNIQUE(branch_id, closing_date) evita doble corte por sucursal/día.
     */
    public function up(): void
    {
        Schema::create('cash_closings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('branch_id')->nullable();
            $table->date('closing_date');
            $table->json('totals')->nullable(); // {cash, card, transfer}
            $table->integer('payment_count')->default(0);
            $table->json('payments_detail')->nullable(); // lista de pagos incluidos
            $table->text('notes')->nullable();
            $table->uuid('closed_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('branch_id')->references('id')->on('branches')
                ->onUpdate('cascade')->onDelete('set null');
            $table->foreign('closed_by')->references('id')->on('users')
                ->onUpdate('cascade')->onDelete('set null');

            $table->unique(['branch_id', 'closing_date']);
            $table->index(['closing_date', 'branch_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cash_closings');
    }
};
