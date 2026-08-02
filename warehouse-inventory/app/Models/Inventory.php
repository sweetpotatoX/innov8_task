<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Inventory extends Model
{
    use HasFactory;

    /**
     * The table associated with the model.
     * Overridden because Laravel would default to 'inventories'.
     */
    protected $table = 'inventory';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'product_id',
        'warehouse_id',
        'total_quantity',
        'reserved_quantity',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'total_quantity' => 'integer',
            'reserved_quantity' => 'integer',
        ];
    }

    /**
     * Computed available quantity: total minus reserved.
     */
    protected function availableQuantity(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->total_quantity - $this->reserved_quantity,
        );
    }

    /**
     * Scope the query to the inventory row for a product/warehouse pair.
     */
    public function scopeForProductWarehouse(Builder $query, int $productId, int $warehouseId): Builder
    {
        return $query->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId);
    }

    /**
     * The product this inventory record tracks.
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * The warehouse this inventory record belongs to.
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * Movement audit log entries for this inventory record.
     */
    public function movements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class);
    }
}
