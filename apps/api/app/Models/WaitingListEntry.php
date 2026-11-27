<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class WaitingListEntry extends Model
{
    use HasUuids, SoftDeletes;

    public const STATUS_WAITING = 'waiting';
    public const STATUS_IN_CHAIR = 'in_chair';
    public const STATUS_IN_XRAY = 'in_xray';
    public const STATUS_IN_CHECKOUT = 'in_checkout';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_NO_SHOW = 'no_show';

    public const ACTIVE_STATUSES = [
        self::STATUS_WAITING,
        self::STATUS_IN_CHAIR,
        self::STATUS_IN_XRAY,
        self::STATUS_IN_CHECKOUT,
    ];

    public const PRIORITY_RANK = [
        'urgent' => 3,
        'pregnant' => 2,
        'disability' => 1,
        'normal' => 0,
    ];

    public const TRANSITIONS = [
        self::STATUS_WAITING => [self::STATUS_IN_CHAIR, self::STATUS_IN_XRAY, self::STATUS_IN_CHECKOUT, self::STATUS_COMPLETED, self::STATUS_NO_SHOW],
        self::STATUS_IN_XRAY => [self::STATUS_IN_CHAIR, self::STATUS_IN_CHECKOUT, self::STATUS_COMPLETED, self::STATUS_NO_SHOW],
        self::STATUS_IN_CHAIR => [self::STATUS_IN_XRAY, self::STATUS_IN_CHECKOUT, self::STATUS_COMPLETED, self::STATUS_NO_SHOW],
        self::STATUS_IN_CHECKOUT => [self::STATUS_COMPLETED],
        self::STATUS_COMPLETED => [],
        self::STATUS_NO_SHOW => [],
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'estimated_wait_minutes' => 'integer',
            'checked_in_at' => 'datetime',
            'called_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function dentist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dentist_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function getWaitMinutesAttribute(): int
    {
        return (int) $this->checked_in_at?->diffInMinutes(now()) ?? 0;
    }
}