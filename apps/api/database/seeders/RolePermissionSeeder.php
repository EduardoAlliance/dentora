<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Crea los permisos granulares y los asigna a los roles por defecto.
 * Idempotente: puede ejecutarse varias veces sin duplicar.
 *
 * Ejecutar dentro del contexto de un tenant (tenancy inicializado).
 */
class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $config = config('permissions', []);
        $groups = $config['groups'] ?? [];
        $roleDefaults = $config['role_defaults'] ?? [];

        $allPermissions = collect($groups)->flatten()->unique()->values()->all();

        foreach ($allPermissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        foreach ($roleDefaults as $roleName => $permissions) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);

            if ($permissions === '*') {
                $role->syncPermissions($allPermissions);
                continue;
            }

            $existing = collect($permissions)->filter(
                fn ($p) => Permission::where('name', $p)->exists()
            )->values()->all();

            $role->syncPermissions($existing);
        }

        $this->syncUserRoles();
    }

    /**
     * Asegura que cada usuario tenga asignado su rol spatie basado en la
     * columna `role` (fuente de verdad de la app).
     */
    private function syncUserRoles(): void
    {
        User::query()
            ->whereNotNull('role')
            ->chunkById(100, function ($users) {
                foreach ($users as $user) {
                    if ($user->role === null) {
                        continue;
                    }

                    if (!$user->hasRole($user->role)) {
                        $user->syncRoles([$user->role]);
                    }
                }
            });
    }
}
