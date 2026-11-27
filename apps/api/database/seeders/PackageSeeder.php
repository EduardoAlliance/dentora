<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Package;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class PackageSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the packages table (SaaS billing plans).
     */
    public function run(): void
    {
        $packages = [
            [
                'slug' => 'basic',
                'name' => 'Básico',
                'price' => 999.00,
                'max_clinics' => 1,
                'max_users' => 50,
                'features' => [
                    'Gestión de Citas',
                    'Historial Clínico',
                    'Recetas Digitales',
                    'Odontograma',
                    'Soporte Email',
                ],
                'color' => 'primary',
                'sort_order' => 1,
            ],
            [
                'slug' => 'premium',
                'name' => 'Premium',
                'price' => 1499.00,
                'max_clinics' => 3,
                'max_users' => 100,
                'features' => [
                    'Todas las Básicas',
                    'Reportes Avanzados',
                    'Recordatorios SMS/WhatsApp',
                    'Integración Lab Externo',
                    'Soporte Prioritario',
                ],
                'color' => 'warning',
                'sort_order' => 2,
            ],
            [
                'slug' => 'enterprise',
                'name' => 'Enterprise',
                'price' => 1999.00,
                'max_clinics' => 10,
                'max_users' => 150,
                'features' => [
                    'Todas las Premium',
                    'API Acceso',
                    'White Label',
                    'Multi-sede',
                    'Soporte Dedicado',
                    'Campos Personalizados',
                ],
                'color' => 'success',
                'sort_order' => 3,
            ],
        ];

        foreach ($packages as $pkg) {
            Package::firstOrCreate(
                ['slug' => $pkg['slug']],
                [
                    'name' => $pkg['name'],
                    'price' => $pkg['price'],
                    'max_clinics' => $pkg['max_clinics'],
                    'max_users' => $pkg['max_users'],
                    'features' => $pkg['features'],
                    'color' => $pkg['color'],
                    'sort_order' => $pkg['sort_order'],
                    'is_active' => true,
                    'id' => Str::uuid()->toString(),
                ]
            );
        }

        $this->command?->info('Packages basic/premium/enterprise creados.');
    }
}