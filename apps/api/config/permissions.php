<?php

return [
    /*
     * Catálogo de permisos granulares por módulo. Las claves se usan como
     * `name` en spatie/laravel-permission y en el middleware `tenant_permission`.
     */
    'groups' => [
        'Pacientes' => [
            'patients.view',
            'patients.create',
            'patients.edit',
            'patients.delete',
        ],
        'Citas' => [
            'appointments.view',
            'appointments.create',
            'appointments.edit',
            'appointments.cancel',
        ],
        'Facturación' => [
            'invoices.view',
            'invoices.create',
            'invoices.pay',
        ],
        'Caja' => [
            'cash.view',
            'cash.close',
        ],
        'Inventario' => [
            'inventory.view',
            'inventory.manage',
        ],
        'Catálogo' => [
            'catalog.view',
            'catalog.manage',
        ],
        'Expediente y operación clínica' => [
            'clinical.view',
            'clinical.write',
            'clinical.sign',
            'plans.view',
            'plans.manage',
            'schedules.manage',
        ],
        'Administración del servicio' => [
            'saas-billing.manage',
            'notifications.manage',
        ],
        'WhatsApp' => [
            'whatsapp.manage',
        ],
        'CRM / Recall' => [
            'recall.send',
        ],
        'Inbox' => [
            'conversations.reply',
        ],
        'Configuración' => [
            'settings.manage',
            'roles.manage',
        ],
    ],

    /*
     * Asignación por defecto de cada rol. '*' = todos los permisos del catálogo.
     * Estos valores se aplican en RolePermissionSeeder (idempotente).
     */
    'role_defaults' => [
        'clinic_admin' => '*',
        'receptionist' => [
            'patients.view', 'patients.create', 'patients.edit',
            'appointments.view', 'appointments.create', 'appointments.edit', 'appointments.cancel',
            'invoices.view', 'invoices.pay',
            'cash.view', 'cash.close',
            'conversations.reply', 'recall.send',
            'plans.view', 'catalog.view', 'schedules.manage',
        ],
        'assistant' => [
            'patients.view', 'appointments.view', 'invoices.view',
            'catalog.view',
        ],
        'accountant' => [
            'invoices.view', 'invoices.create', 'invoices.pay',
            'cash.view', 'cash.close', 'catalog.manage', 'patients.view',
            'inventory.view', 'inventory.manage',
            'catalog.view', 'plans.view',
        ],
        'dentist' => [
            'patients.view', 'patients.edit',
            'appointments.view', 'appointments.create', 'appointments.edit', 'appointments.cancel',
            'invoices.view', 'conversations.reply',
            'inventory.view',
            'clinical.view', 'clinical.write', 'clinical.sign',
            'plans.view', 'plans.manage', 'catalog.view', 'schedules.manage',
        ],
        'patient' => [],
    ],
];
