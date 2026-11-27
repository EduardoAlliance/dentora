<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class WhatsAppAccount extends Model
{
    use HasUuids, SoftDeletes;

    protected $connection = 'central';
    protected $table = 'whatsapp_accounts';

    public const STATUS_CONNECTED = 'connected';
    public const STATUS_DISCONNECTED = 'disconnected';

    protected $guarded = [];

    protected $casts = [
        'access_token' => 'encrypted',
        'deleted_at' => 'datetime',
    ];

    public function scopeConnected($query)
    {
        return $query->where('status', self::STATUS_CONNECTED);
    }

    public function scopeForTenant($query, string $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }

    public function isConnected(): bool
    {
        return $this->status === self::STATUS_CONNECTED;
    }
}
