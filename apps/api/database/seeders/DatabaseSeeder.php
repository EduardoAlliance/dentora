<?php

namespace Database\Seeders;

use App\Models\Package;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SuperAdmin;
use App\Models\Tenant;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the central database (dental_central).
     */
    public function run(): void
    {
        // 1. SaaS Billing Packages (new)
        $this->call(PackageSeeder::class);

        // 2. Legacy Feature Plans (for feature limits within tenant)
        $plans = [
            [
                'name' => 'Starter',
                'slug' => 'starter',
                'price_mxn' => 499.00,
                'limits' => [
                    'max_branches' => 1,
                    'max_users' => 5,
                    'max_patients' => 500,
                    'features' => ['patients', 'appointments', 'waiting_list'],
                ],
            ],
            [
                'name' => 'Pro',
                'slug' => 'pro',
                'price_mxn' => 999.00,
                'limits' => [
                    'max_branches' => 3,
                    'max_users' => 15,
                    'max_patients' => 3000,
                    'features' => ['patients', 'appointments', 'waiting_list', 'odontogram', 'clinical_notes', 'treatments', 'invoices', 'notifications'],
                ],
            ],
            [
                'name' => 'Enterprise',
                'slug' => 'enterprise',
                'price_mxn' => 2499.00,
                'limits' => [
                    'max_branches' => null,
                    'max_users' => null,
                    'max_patients' => null,
                    'features' => ['patients', 'appointments', 'waiting_list', 'odontogram', 'clinical_notes', 'treatments', 'invoices', 'notifications', 'inventory', 'reports', 'patient_portal'],
                ],
            ],
        ];

        foreach ($plans as $plan) {
            Plan::firstOrCreate(
                ['slug' => $plan['slug']],
                [
                    'name' => $plan['name'],
                    'price_mxn' => $plan['price_mxn'],
                    'limits' => $plan['limits'],
                    'is_active' => true,
                    'id' => Str::uuid()->toString(),
                ]
            );
        }

        $this->command?->info('Planes starter/pro/enterprise creados.');

        // Super admin demo
        SuperAdmin::firstOrCreate(
            ['email' => 'admin@dental-system.test'],
            [
                'name' => 'Super Admin',
                'password' => 'password',
                'phone' => null,
                'is_active' => true,
            ]
        );

        $this->command?->info("Super admin 'admin@dental-system.test' / 'password' creado.");

        // Tenants de prueba: sonrisa + dentalplus (dominios registrados para identificación)
        $defaultPackage = Package::where('slug', 'basic')->first();
        
        foreach ([
            ['id' => 'sonrisa', 'name' => 'Clinica Sonrisa', 'rfc' => 'SONR-789012', 'domain' => 'sonrisa.dental-system.test', 'package_slug' => 'basic'],
            ['id' => 'dentalplus', 'name' => 'Dental Plus', 'rfc' => 'DPLU-345678', 'domain' => 'dentalplus.dental-system.test', 'package_slug' => 'premium'],
        ] as $t) {
            $pkg = Package::where('slug', $t['package_slug'])->first();
            
            $tenant = Tenant::firstOrCreate(
                ['id' => $t['id']],
                [
                    'name' => $t['name'],
                    'rfc' => $t['rfc'],
                    'plan' => $t['package_slug'],
                    'package_id' => $pkg?->id,
                    'status' => 'active',
                    'billing_start_date' => now()->addDays(15),
                    'billing_cycle_day' => now()->addDays(15)->day,
                    'settings' => ['timezone' => 'America/Mexico_City', 'currency' => 'MXN'],
                ]
            );
            $tenant->domains()->firstOrCreate(['domain' => $t['domain']]);
            
            Subscription::firstOrCreate(
                ['tenant_id' => $t['id']],
                [
                    'plan_id' => Plan::where('slug', 'pro')->value('id'),
                    'status' => 'active',
                    'trial_ends_at' => now()->addDays(14),
                    'id' => Str::uuid()->toString(),
                ]
            );
            $this->command?->info('Tenant de prueba ' . $t['id'] . ' registrado (' . $t['domain'] . ') con plan ' . $t['package_slug'] . '.');
        }

        // BUG RESUELTO: el pipeline stancl (Tenant::save()) funciona cuando la conexión
        // template NO se llama 'tenant' (nombre reservado por el paquete). Ver config/tenancy.php.
        $this->command?->info('BUG RESUELTO: template connection renombrada a mysql (fix DatabaseManagerNotRegisteredException).');
    }
}