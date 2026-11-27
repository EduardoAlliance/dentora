<?php

return [
    /*
    |--------------------------------------------------------------------------
    | SaaS Billing Configuration
    |--------------------------------------------------------------------------
    |
    | Configuración del sistema de facturación del SaaS (pago de renta
    | mensual de las clínicas).
    |
    */

    // Días de prueba gratis al crear un tenant
    'free_days' => env('SAAS_FREE_DAYS', 15),

    // Días de gracia después de la fecha de vencimiento antes de desactivar
    'grace_period_days' => env('SAAS_GRACE_PERIOD_DAYS', 3),

    // Tipo de facturación: 'postpaid' (paga después de usar) o 'prepaid'
    'billing_type' => env('SAAS_BILLING_TYPE', 'postpaid'),

    // Hora del día (0-23) para ejecutar el cron de generación de pagos
    'generation_hour' => env('SAAS_GENERATION_HOUR', 9),

    // Hora para ejecutar el cron de desactivación por morosidad
    'deactivation_hour' => env('SAAS_DEACTIVATION_HOUR', 10),

    // Moneda
    'currency' => env('SAAS_CURRENCY', 'MXN'),

    // Local development uses manual payment. Set to mercadopago in production.
    'payment_gateway' => env('SAAS_PAYMENT_GATEWAY', 'manual'),

    // Formato de fecha para periodos
    'date_format' => 'd/m/Y',

    // Permitir override de precio por tenant (monto_mensualidad)
    'allow_price_override' => false,
];