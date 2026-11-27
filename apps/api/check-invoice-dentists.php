<?php

/**
 * Diagnóstico temporal: dentistas en facturas.
 * Ejecutar desde apps/api:
 *   & "C:\laragon\bin\php\php-8.4.14-nts-Win32-vs17-x64\php.exe" check-invoice-dentists.php
 * Borrar este archivo después de usarlo.
 */

require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Invoice;
use App\Models\Treatment;

$invoices = Invoice::query()->orderByDesc('created_at')->limit(3)->get();

foreach ($invoices as $inv) {
    echo '== Factura '.$inv->serie.'-'.$inv->invoice_number
        .' ('.$inv->created_at.') status='.$inv->status.PHP_EOL;

    $treatments = Treatment::query()
        ->where('invoice_id', $inv->id)
        ->get(['id', 'name', 'dentist_id']);

    echo '   Tratamientos vinculados: '.$treatments->count().PHP_EOL;
    foreach ($treatments as $t) {
        echo '   - '.$t->name.' | dentist_id='.($t->dentist_id ?? 'NULL').PHP_EOL;
    }

    if ($treatments->isEmpty()) {
        echo '   (factura creada con items manuales, sin tratamientos)'.PHP_EOL;
    }
    echo PHP_EOL;
}

$nullDentist = Treatment::whereNull('dentist_id')->count();
$total = Treatment::count();
echo "Tratamientos totales: {$total} | con dentist_id NULL: {$nullDentist}".PHP_EOL;
