<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\User\StoreUserRequest;
use App\Http\Requests\Api\User\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Usuarios del tenant (staff). Listado usado por la agenda (dentistas);
 * store/update alimentan el módulo de Usuarios de Configuración.
 */
class UserController extends Controller
{
    public function dentists(): \Illuminate\Http\JsonResponse
    {
        return response()->json([
            'data' => User::where('role', 'dentist')->where('is_active', true)
                ->orderBy('name')->get(['id', 'name', 'branch_id']),
        ]);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = User::query()
            ->with('branch:id,name')
            ->orderBy('name');

        if ($request->has('role')) {
            $role = (string) $request->query('role');
            $query->where(fn ($q) => $q
                ->where('role', $role)
                ->orWhereHas('roles', fn ($r) => $r->where('name', $role)));
        }

        if ($request->has('branch_id')) {
            $query->where('branch_id', $request->query('branch_id'));
        }

        if ($request->boolean('active_only')) {
            $query->where('is_active', true);
        }

        return UserResource::collection($query->get());
    }

    public function store(StoreUserRequest $request): UserResource
    {
        $payload = $request->validated();
        abort_if(($payload['role'] ?? null) === 'clinic_admin' && $request->user()->role !== 'clinic_admin', 403);

        // Defensa en profundidad: nadie sin `roles.manage` puede fijar el rol.
        if (! $request->user()->hasPermissionTo('roles.manage')) {
            unset($payload['role']);
        }

        $user = User::create($payload);
        $this->syncSpatieRole($user, (string) ($payload['role'] ?? 'receptionist'));

        return new UserResource($user->load('branch:id,name'));
    }

    public function update(UpdateUserRequest $request, User $user): UserResource
    {
        $data = $request->validated();

        if (($data['password'] ?? null) === null || $data['password'] === '') {
            unset($data['password']);
        }

        // Defensa en profundidad: nadie sin `roles.manage` puede cambiar el rol.
        if (! $request->user()->hasPermissionTo('roles.manage')) {
            unset($data['role']);
        }

        DB::transaction(function () use ($request, $user, $data): void {
            $admins = User::where('role', 'clinic_admin')->orderBy('id')->lockForUpdate()->get();
            $user->refresh();
            $nextRole = $data['role'] ?? $user->role;
            $nextActive = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $user->is_active;

            abort_if(($nextRole === 'clinic_admin' || $user->role === 'clinic_admin')
                && $request->user()->role !== 'clinic_admin', 403);
            abort_if($user->role === 'clinic_admin' && $user->is_active
                && ($nextRole !== 'clinic_admin' || ! $nextActive)
                && ! $admins->contains(fn (User $admin) => $admin->id !== $user->id && $admin->is_active), 422,
                'La clínica debe conservar un administrador activo.');

            $user->update($data);
            if (array_key_exists('role', $data)) {
                $this->syncSpatieRole($user, (string) $data['role']);
            }
        });

        return new UserResource($user->load('branch:id,name'));
    }

    /**
     * Spatie complementa la columna `role`; solo asignamos si el rol ya
     * existe en el tenant (los base vienen del seeder).
     */
    private function syncSpatieRole(User $user, string $role): void
    {
        if (\Spatie\Permission\Models\Role::where('name', $role)->exists()) {
            $user->syncRoles([$role]);
        }
    }
}
