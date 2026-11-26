<?php

namespace App\Models\Shop;

use Database\Factories\Shop\OrderItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    /** @use HasFactory<OrderItemFactory> */
    use HasFactory;

    protected $table = 'shop_order_items';

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['unit_price' => 'decimal:2'];
    }

    /** An order's total is the sum of its items, kept so by every item write. */
    protected static function booted(): void
    {
        static::saving(function (OrderItem $item): void {
            $item->unit_price ??= $item->product?->price;
        });
        static::saved(fn (OrderItem $item) => $item->order?->recalculateTotal());
        static::deleted(fn (OrderItem $item) => $item->order?->recalculateTotal());
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
