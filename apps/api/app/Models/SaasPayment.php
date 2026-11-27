<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class SaasPayment extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $connection = 'central';

    public $incrementing = false;
    protected $keyType = 'string';

    public const STATUS_PENDING = 'pendiente';
    public const STATUS_PAID = 'pagado';
    public const STATUS_OVERDUE = 'vencido';
    public const STATUS_FAILED = 'fallido';
    public const STATUS_CANCELLED = 'cancelado';

    protected $guarded = [];

    protected $casts = [
        'paid_at' => 'datetime',
        'due_date' => 'date',
        'billing_period_start' => 'date',
        'billing_period_end' => 'date',
        'amount' => 'decimal:2',
    ];

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($payment) {
            if (empty($payment->uuid)) {
                $payment->uuid = (string) Str::uuid();
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    public function processedBy(): BelongsTo
    {
        return $this->belongsTo(\App\Models\SuperAdmin::class, 'processed_by_user_id');
    }

    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function scopeOverdue($query)
    {
        return $query->where('status', self::STATUS_OVERDUE);
    }

    public function scopePaid($query)
    {
        return $query->where('status', self::STATUS_PAID);
    }

    public function scopeDebt($query)
    {
        return $query->whereIn('status', [
            self::STATUS_PENDING,
            self::STATUS_OVERDUE,
            self::STATUS_FAILED,
        ]);
    }

    public function scopeForTenant($query, string $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }
}