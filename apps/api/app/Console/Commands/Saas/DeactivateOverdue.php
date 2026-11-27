<?php

declare(strict_types=1);

namespace App\Console\Commands\Saas;

use App\Services\Saas\BillingService;
use Illuminate\Console\Command;

class DeactivateOverdue extends Command
{
    protected $signature = 'saas:deactivate-overdue';
    protected $description = 'Deactivate tenants with overdue SaaS payments';

    public function __construct(
        private readonly BillingService $billingService
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $this->info('Verificando pagos SaaS vencidos...');
        
        $stats = $this->billingService->deactivateOverdueTenants();

        $this->info("Clínicas desactivadas: {$stats['clinics_with_overdue']}");
        $this->info("Fecha de corte: {$stats['cutoff_date']}");

        if ($stats['clinics_with_overdue'] > 0) {
            $this->warn('Se desactivaron clínicas por pagos vencidos.');
        } else {
            $this->info('No hay clínicas con pagos vencidos.');
        }

        return Command::SUCCESS;
    }
}