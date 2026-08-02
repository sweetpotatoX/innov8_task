<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class InventoryMovement extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'inventory_id',
        'movement_type',
        'quantity',
        'reference_type',
        'reference_id',
        'notes',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
        ];
    }

    /**
     * Record a movement against an inventory row, optionally referencing a source model.
     */
    public static function log(Inventory $inventory, string $movementType, int $quantity, ?Model $reference = null): self
    {
        return static::create([
            'inventory_id' => $inventory->id,
            'movement_type' => $movementType,
            'quantity' => $quantity,
            'reference_type' => $reference !== null ? $reference::class : null,
            'reference_id' => $reference?->getKey(),
        ]);
    }

    /**
     * The inventory record this movement applies to.
     */
    public function inventory(): BelongsTo
    {
        return $this->belongsTo(Inventory::class);
    }

    /**
     * The polymorphic reference (Reservation, Shipment, etc.).
     */
    public function reference(): MorphTo
    {
        return $this->morphTo();
    }
}
