<?php

namespace Database\Factories\Shop;

use App\Models\Shop\Order;
use App\Models\Shop\OrderItem;
use App\Models\Shop\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<OrderItem> */
class OrderItemFactory extends Factory
{
    protected $model = OrderItem::class;

    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'product_id' => Product::factory(),
            'qty' => $this->faker->numberBetween(1, 3),
            // The item's price is the product's, never a free draw.
            'unit_price' => fn (array $attributes): mixed => Product::query()->whereKey($attributes['product_id'])->value('price'),
        ];
    }
}
