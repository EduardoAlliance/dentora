<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\SyncRolePermissionsRequest;
use Illuminate\Http\JsonResponse;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Expone la matriz de roles × permisos y permite reconfigurarla.
 */
class RolePermissionController extends Controller
{
    /**
     * Catálogo de permisos agrupados + roles con sus permisos asignados.
     */
    public function index(): JsonResponse
    {
        $groups = config('permissions.groups', []);

        $roles = Role::query()
            ->orderBy('name')
            ->get()
            ->map(fn (Role $role) => [
                'name' => $role->name,
                'permissions' => $role->permissions->pluck('name')->values()->all(),
            ]);

        $allPermissions = collect($groups)->flatten()->unique()->values()->all();

        return response()->json([
            'groups' => $groups,
            'roles' => $roles,
            'permissions' => $allPermissions,
        ]);
    }

    /**
     * Reemplaza los permisos de un rol (sincronización total).
     */
    public function sync(SyncRolePermissionsRequest $request, string $role): JsonResponse
    {
        abort_unless($request->user()->role === 'clinic_admin', 403);
        abort_if($role === 'patient', 403);
        $roleModel = Role::where('name', $role)->firstOrFail();

        $validPermissions = Permission::query()
            ->whereIn('name', $request->validated('permissions'))
            ->pluck('name')
            ->values()
            ->all();

        abort_if($role === 'clinic_admin' && ! in_array('roles.manage', $validPermissions, true), 422,
            'El rol administrador debe conservar el permiso de administrar roles.');

        $roleModel->syncPermissions($validPermissions);

        return response()->json([
            'message' => 'Permisos actualizados.',
            'role' => $roleModel->name,
            'permissions' => $roleModel->permissions->pluck('name')->values()->all(),
        ]);
    }
}
