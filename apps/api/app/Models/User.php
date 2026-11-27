<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * Usuario de TENANT (tabla `users` de la DB `tenant_*`).
 *
 * No lleva `tenant_id`: el aislamiento es por base de datos separada.
 */
class User extends Authenticatable implements \OwenIt\Auditing\Contracts\Auditable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, HasUuids, SoftDeletes, HasRoles, HasApiTokens, \OwenIt\Auditing\Auditable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'name',
        'email',
        'password',
        'role',
        'phone',
        'professional_license',
        'specialty',
        'avatar',
        'last_login_at',
        'is_active',
        'patient_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'last_login_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function isPatient(): bool
    {
        return $this->hasRole('patient') || $this->role === 'patient';
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole('super_admin') || $this->role === 'super_admin';
    }

    public function isTenantUser(): bool
    {
        return ! $this->isSuperAdmin();
    }

    public function isDentist(): bool
    {
        return $this->hasRole('dentist') || $this->role === 'dentist';
    }

    /**
     * Mantiene sincronizado el rol spatie con la columna `role` (fuente de
     * verdad de la app). Así los permisos granulares funcionan para cualquier
     * usuario creado en runtime, no solo los sembrados.
     */
    protected static function booted(): void
    {
        static::updated(function (self $user): void {
            if ($user->wasChanged('is_active') && ! $user->is_active) {
                $user->tokens()->delete();
            }
        });

        static::saved(function (self $user): void {
            if ($user->role !== null && ! $user->hasRole($user->role)) {
                $user->syncRoles([$user->role]);
            }
        });
    }

    /**
     * Enlace de recuperación lo consume Next.js (PASO 11-13), no existe una
     * ruta Laravel de reset para roles tenant.
     */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new \App\Notifications\TenantPasswordResetNotification($token));
    }
}
