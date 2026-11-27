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
     * Central table: SaaS payments for tenant subscriptions.
     */
    public function up(): void
    {
        Schema::create('saas_payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('uuid')->unique();                       // for MercadoPago external_reference

            // Relations
            $table->string('tenant_id');                            // FK to tenants (string PK)
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->uuid('admin_id')->nullable();                   // FK to users in central? No, admin is in tenant DB
            // We store the UUID of the admin user (from tenant DB) for reference

            // Payment details
            $table->decimal('amount', 10, 2);
            $table->string('status')->default('pendiente');         // pendiente, pagado, vencido, fallido, cancelado
            $table->date('due_date');
            $table->timestamp('paid_at')->nullable();

            // Billing period snapshot
            $table->date('billing_period_start');
            $table->date('billing_period_end');
            $table->unsignedInteger('user_count_snapshot')->default(0);
            $table->unsignedInteger('clinic_count_snapshot')->default(1);

            // MercadoPago
            $table->string('mp_preference_id')->nullable();
            $table->string('mp_payment_id')->nullable();
            $table->string('payment_method')->nullable();           // mercadopago, manual, transfer

            // Notes & manual processing
            $table->text('notes')->nullable();
            $table->uuid('processed_by_user_id')->nullable();       // superadmin who marked as paid

            $table->softDeletes();
            $table->timestamps();

            // Indexes
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'due_date']);
            $table->index('mp_preference_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('saas_payments');
    }
};