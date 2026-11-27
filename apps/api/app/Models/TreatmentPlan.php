<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class TreatmentPlan extends Model implements \OwenIt\Auditing\Contracts\Auditable
{
    use HasUuids, SoftDeletes, \OwenIt\Auditing\Auditable;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_PROPOSED = 'proposed';
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_COMPLETED = 'completed';

    public const TRANSITIONS = [
        self::STATUS_DRAFT => [self::STATUS_PROPOSED, self::STATUS_REJECTED, self::STATUS_ACCEPTED],
        self::STATUS_PROPOSED => [self::STATUS_ACCEPTED, self::STATUS_REJECTED, self::STATUS_DRAFT],
        self::STATUS_ACCEPTED => [self::STATUS_COMPLETED, self::STATUS_REJECTED],
        self::STATUS_REJECTED => [self::STATUS_PROPOSED, self::STATUS_ACCEPTED],
        self::STATUS_COMPLETED => [],
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'total_estimated_mxn' => 'decimal:2',
            'accepted_at' => 'datetime',
            'valid_until' => 'date',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function dentist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dentist_id');
    }

    public function treatments(): HasMany
    {
        return $this->hasMany(Treatment::class);
    }
}