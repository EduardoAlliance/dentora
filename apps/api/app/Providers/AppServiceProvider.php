<?php

declare(strict_types=1);

namespace App\Providers;

use App\Events\PatientRecordAccessed;
use App\Listeners\WriteRecordAccessLog;
use App\Services\Messaging\MessagingManager;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(MessagingManager::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Event::listen(PatientRecordAccessed::class, WriteRecordAccessLog::class);

        $this->loadMigrationsFrom(database_path('migrations/central'));

        // Panel de Super Admin (dominio central) — sesión clásica + Inertia.
        Route::middleware('web')
            ->group(base_path('routes/central.php'));
    }
}