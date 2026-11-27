<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('treatment_plans', function (Blueprint $table) {
            $table->timestamp('accepted_at')->nullable()->after('status');
            $table->uuid('accepted_by')->nullable()->after('accepted_at');
            $table->text('rejected_reason')->nullable()->after('accepted_by');
            $table->date('valid_until')->nullable()->after('rejected_reason');

            $table->foreign('accepted_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('treatment_plans', function (Blueprint $table) {
            $table->dropForeign(['accepted_by']);
            $table->dropColumn(['accepted_at', 'accepted_by', 'rejected_reason', 'valid_until']);
        });
    }
};
