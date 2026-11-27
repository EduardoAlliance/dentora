<?php

declare(strict_types=1);

namespace App\Console\Commands\Saas;

use App\Services\Saas\BillingService;
use Illuminate\Console\Command;

class GenerateMonthlyPayments extends Command
{
    protected $signature = 'saas:generate-monthly-payments
                            {--force : Generate a test payment without waiting for the cycle date or trial end}
                            {--tenant= : Generate a payment only for this tenant ID}';
    protected $description = 'Generate monthly SaaS payments for tenants whose billing cycle day is today';

    public function __construct(
        private readonly BillingService $billingService
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $this->info('Iniciando generación de pagos mensuales SaaS...');
        
        $stats = $this->billingService->generateMonthlyPayments(
            force: (bool) $this->option('force'),
            tenantId: $this->option('tenant'),
        );

        $this->info("Pagos creados: {$stats['payments_created']}");
        $this->info("Monto total: $" . number_format($stats['total_amount'], 2) . ' MXN');
        $this->info("Clínicas procesadas: {$stats['clinics_processed']}");
        $this->info("Fecha de facturación: {$stats['billing_date']}");

        if (!empty($stats['errors'])) {
            $this->error('Errores encontrados:');
            foreach ($stats['errors'] as $error) {
                $this->error("  - {$error['tenant_name']} ({$error['tenant_id']}): {$error['error']}");
            }
            return Command::FAILURE;
        }

        $this->info('Generación de pagos completada exitosamente.');
        return Command::SUCCESS;
    }
}