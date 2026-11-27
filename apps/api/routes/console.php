<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('appointments:send-reminders')->hourly();
Schedule::command('appointments:send-followups')->daily();
Schedule::command('patients:recall')->daily();
Schedule::command('tenants:run sanctum:prune-expired --option=hours=24')->daily()->withoutOverlapping();

// SaaS Billing
Schedule::command('saas:generate-monthly-payments')
    ->daily()
    ->at(config('saas_billing.generation_hour', 9) . ':00')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('saas:deactivate-overdue')
    ->daily()
    ->at(config('saas_billing.deactivation_hour', 10) . ':00')
    ->withoutOverlapping()
    ->onOneServer();
