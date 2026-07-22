<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Reservation extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'product_id',
        'warehouse_id',
        'order_id',
        'quantity',
        'status',
        'expires_at',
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
            'expires_at' => 'datetime',
        ];
    }

    /**
     * The product being reserved.
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * The warehouse the stock is reserved from.
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * The order this reservation is for.
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * The inventory record matching this reservation's product + warehouse.
     * Not a standard FK relationship — resolved via compound lookup.
     */
    public function inventory(): BelongsTo
    {
        // Use a query scope approach: look up by product_id + warehouse_id
        // This returns the first matching inventory record.
        return $this->belongsTo(Inventory::class, 'product_id', 'product_id')
            ->where('inventory.warehouse_id', $this->warehouse_id);
    }

    /**
     * Status change history for this reservation.
     */
    public function history(): HasMany
    {
        return $this->hasMany(ReservationHistory::class);
    }
}
