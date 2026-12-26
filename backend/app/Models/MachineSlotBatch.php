<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MachineSlotBatch extends Model
{
    protected $fillable = [
        'machine_id',
        'slot_id',
        'product_id',
        'quantity_added',
        'quantity_remaining',
        'quantity_reserved',
        'filled_at',
        'shelf_life_minutes',
        'expires_at',
        'restock_status',
        'performed_by',
    ];

    protected $casts = [
        'quantity_added' => 'integer',
        'quantity_remaining' => 'integer',
        'quantity_reserved' => 'integer',
        'shelf_life_minutes' => 'integer',
        'filled_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class);
    }

    public function slot(): BelongsTo
    {
        return $this->belongsTo(
            MachineSlot::class,
            'slot_id'
        );
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function performer(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'performed_by'
        );
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(
            OrderItemBatchAllocation::class,
            'batch_id'
        );
    }

    /**
     * Sisa masa simpan dalam detik (negatif bila lewat batas, null bila tak ada expires_at).
     */
    public function remainingSeconds(?\DateTimeInterface $now = null): ?int
    {
        if ($this->expires_at === null) {
            return null;
        }

        return (int) \Illuminate\Support\Carbon::instance($now ?? now())
            ->diffInSeconds($this->expires_at, false);
    }

    /**
     * Status masa simpan: safe, near_expiry, expired, atau unknown.
     */
    public function shelfLifeStatus(?\DateTimeInterface $now = null): string
    {
        $remaining = $this->remainingSeconds($now);

        if ($remaining === null) {
            return 'unknown';
        }

        if ($remaining <= 0) {
            return 'expired';
        }

        $ratio = (float) config('vending.near_expiry_ratio', 0.2);

        if (
            $this->shelf_life_minutes
            && $remaining <= $this->shelf_life_minutes * 60 * $ratio
        ) {
            return 'near_expiry';
        }

        return 'safe';
    }

    public function availableQuantity(): int
    {
        return max(
            0,
            $this->quantity_remaining - $this->quantity_reserved
        );
    }
}
