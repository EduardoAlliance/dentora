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
     * Add SaaS billing columns to tenants table.
     */
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            // Foreign key to packages
            $table->foreignUuid('package_id')
                ->nullable()
                ->constrained('packages')
                ->nullOnDelete()
                ->after('plan');

            // Billing cycle
            $table->date('billing_start_date')->nullable()->after('package_id');
            $table->unsignedTinyInteger('billing_cycle_day')->nullable()->after('billing_start_date');

            // Status is already there (active/inactive), we'll use it for overdue deactivation
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropConstrainedForeignId('package_id');
            $table->dropColumn(['billing_start_date', 'billing_cycle_day']);
        });
    }
};