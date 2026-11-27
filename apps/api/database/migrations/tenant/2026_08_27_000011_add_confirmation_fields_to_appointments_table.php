<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            if (! Schema::hasColumn('appointments', 'confirmation_token')) {
                $table->string('confirmation_token')->nullable()->unique();
            }
            if (! Schema::hasColumn('appointments', 'confirmation_sent_at')) {
                $table->timestamp('confirmation_sent_at')->nullable();
            }
            if (! Schema::hasColumn('appointments', 'reminder_24h_at')) {
                $table->timestamp('reminder_24h_at')->nullable();
            }
            if (! Schema::hasColumn('appointments', 'reminder_2h_at')) {
                $table->timestamp('reminder_2h_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            if (Schema::hasColumn('appointments', 'reminder_2h_at')) {
                $table->dropColumn('reminder_2h_at');
            }
            if (Schema::hasColumn('appointments', 'reminder_24h_at')) {
                $table->dropColumn('reminder_24h_at');
            }
            if (Schema::hasColumn('appointments', 'confirmation_sent_at')) {
                $table->dropColumn('confirmation_sent_at');
            }
            if (Schema::hasColumn('appointments', 'confirmation_token')) {
                $table->dropColumn('confirmation_token');
            }
        });
    }
};
