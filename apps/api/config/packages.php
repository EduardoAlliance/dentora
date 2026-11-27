<?php

return [
    /*
    |--------------------------------------------------------------------------
    | SaaS Billing Packages
    |--------------------------------------------------------------------------
    |
    | Define los planes de facturación del SaaS para clínicas dentales.
    | Cada plan tiene límites de clínicas y usuarios, y un precio mensual.
    |
    */

    'plans' => [
        'basic' => [
            'name' => 'Básico',
            'slug' => 'basic',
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
        ],
        'premium' => [
            'name' => 'Premium',
            'slug' => 'premium',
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
        ],
        'enterprise' => [
            'name' => 'Enterprise',
            'slug' => 'enterprise',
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
        ],
    ],

    'default_package' => 'basic',

    // Features exclusivas de Enterprise (para gates de permisos)
    'enterprise_features' => [
        'audit_logs' => true,
        'custom_branding' => true,
        'api_access' => true,
        'advanced_permissions' => true,
        'bulk_operations' => true,
        'data_export' => true,
        'custom_fields' => true,
        'white_label' => true,
    ],
];