<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Plan (central table). SaaS subscription plans.
 *
 * limits JSON structure:
 * {
 *   "max_branches": 1,
 *   "max_users": 5,
 *   "max_patients": 500,
 *   "features": ["patients", "appointments", "waiting_list"]
 * }
 */
class Plan extends Model
{
    use HasUuids;

    protected $connection = 'central';
    protected $guarded = [];

    protected $casts = [
        'limits' => 'json',
        'price_mxn' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function subscriptions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Subscription::class);
    }
}