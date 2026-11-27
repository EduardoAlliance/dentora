<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryMovement extends Model
{
    use HasUuids;

    public const TYPE_INITIAL = 'initial';
    public const TYPE_ADJUST_IN = 'adjust_in';
    public const TYPE_ADJUST_OUT = 'adjust_out';
    public const TYPE_CONSUMPTION = 'consumption';
    public const TYPE_REVERSAL = 'reversal';
    public const TYPE_SHORTAGE = 'shortage';

    protected $guarded = [];

    protected $casts = [
        'quantity' => 'integer',
        'balance_after' => 'integer',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
