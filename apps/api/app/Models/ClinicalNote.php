<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClinicalNote extends Model implements \OwenIt\Auditing\Contracts\Auditable
{
    use HasUuids, SoftDeletes, \OwenIt\Auditing\Auditable;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'diagnosis' => 'json',
            'procedures_done' => 'json',
            'prescriptions' => 'json',
            'attachments' => 'json',
            'signed_at' => 'datetime',
            'is_locked' => 'boolean',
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

    public function template(): BelongsTo
    {
        return $this->belongsTo(ClinicalNoteTemplate::class, 'template_id');
    }

    public function signer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_by');
    }

    public function treatments(): HasMany
    {
        return $this->hasMany(Treatment::class);
    }

    public function scopeLocked($query): void
    {
        $query->where('is_locked', true);
    }

    public function scopeUnlocked($query): void
    {
        $query->where('is_locked', false);
    }
}