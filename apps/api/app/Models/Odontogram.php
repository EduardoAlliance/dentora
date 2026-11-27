<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Odontogram extends Model implements \OwenIt\Auditing\Contracts\Auditable
{
    use HasUuids, \OwenIt\Auditing\Auditable;

    public const TOOTH_STATUSES = [
        'healthy',
        'caries',
        'filling',
        'crown',
        'implant',
        'absent',
        'fracture',
        'root_fragment',
    ];

    /**
     * States a tooth can reach as the RESULT of a treatment (never diagnostic).
     */
    public const RESULT_STATUSES = ['filling', 'crown', 'implant', 'absent', 'root_fragment'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'data' => 'json',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}