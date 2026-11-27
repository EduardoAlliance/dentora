<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Spatie\Permission\Models\Permission;

class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'branch_id' => $this->branch_id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'professional_license' => $this->professional_license,
            'specialty' => $this->specialty,
            'avatar' => $this->avatar,
            'role' => $this->role,
            'roles' => $this->getRoleNames(),
            'patient_id' => $this->patient_id,
            'is_active' => $this->is_active,
            'tenant_access' => tenant()?->status === 'inactive' ? 'billing' : 'full',
            'last_login_at' => $this->last_login_at,
            'permissions' => Permission::count() > 0
                ? $this->getAllPermissions()->pluck('name')->all()
                : null,
        ];
    }
}
