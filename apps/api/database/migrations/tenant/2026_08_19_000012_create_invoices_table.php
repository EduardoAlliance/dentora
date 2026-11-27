<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Tenant table: invoices. INFORMATIVE ONLY (no SAT timbrado / CFDI fields).
     * items JSON: [{"description":"Limpieza dental","quantity":1,"unit_price":800,"total":800}]
     * Numbering is sequential per tenant (and per serie).
     */
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('patient_id');
            $table->uuid('branch_id')->nullable();
            $table->string('invoice_number'); // e.g. A-0001
            $table->string('serie', 10)->default('A');
            $table->string('status')->default('draft'); // draft / issued / paid / partial / cancelled
            $table->dateTime('issued_at')->nullable();
            $table->dateTime('due_at')->nullable();
            $table->decimal('subtotal', 10, 2)->default(0);
            $table->decimal('tax_rate', 5, 2)->default(16.00); // IVA %
            $table->decimal('tax_amount', 10, 2)->default(0);
            $table->decimal('discount', 10, 2)->default(0);
            $table->decimal('total', 10, 2)->default(0);
            $table->json('items')->nullable();
            $table->text('notes')->nullable();
            $table->string('pdf_path')->nullable();
            $table->string('cancellation_reason')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('patient_id')->references('id')->on('patients')
                ->onUpdate('cascade')->onDelete('cascade');
            $table->foreign('branch_id')->references('id')->on('branches')
                ->onUpdate('cascade')->onDelete('set null');

            $table->unique(['serie', 'invoice_number']);
            $table->index(['status', 'issued_at']);
            $table->index('patient_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};