<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItemBatchAllocation extends Model
{
    protected $fillable = [
        'order_item_id',
        'batch_id',
        'quantity',
    ];

    protected $casts = [
        'quantity' => 'integer',
    ];

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(
            OrderItem::class,
            'order_item_id'
        );
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(
            MachineSlotBatch::class,
            'batch_id'
        );
    }
}
