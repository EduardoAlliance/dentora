<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        $permissions = [
            'clinical.view' => ['dentist'],
            'clinical.write' => ['dentist'],
            'clinical.sign' => ['dentist'],
            'plans.view' => ['dentist', 'receptionist', 'accountant'],
            'plans.manage' => ['dentist'],
            'catalog.view' => ['dentist', 'receptionist', 'assistant', 'accountant'],
            'schedules.manage' => ['dentist', 'receptionist'],
            'saas-billing.manage' => [],
            'notifications.manage' => [],
        ];

        DB::transaction(function () use ($permissions): void {
            foreach ($permissions as $name => $roles) {
                $permission = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);

                if ($permission->wasRecentlyCreated) {
                    Role::where('guard_name', 'web')->whereIn('name', ['clinic_admin', ...$roles])
                        ->get()->each(fn (Role $role) => $role->givePermissionTo($permission));
                }
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Keep permission customizations when rolling back the application.
    }
};
