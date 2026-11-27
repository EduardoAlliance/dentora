<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Patient;
use App\Models\Tenant;
use App\Models\User;

/**
 * Conteos ejecutados dentro de la base de datos de cada tenant.
 * Se usa en el panel central para mostrar usuarios/pacientes por clínica.
 */
final class TenantStats
{
    /**
     * @return array{users: int, patients: int}
     */
    public static function counts(Tenant $tenant): array
    {
        return $tenant->run(fn (): array => [
            'users' => User::count(),
            'patients' => Patient::count(),
        ]);
    }
}