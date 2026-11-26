<?php

namespace Database\Factories\Shop;

use App\Enums\OrderStatus;
use App\Models\Shop\Customer;
use App\Models\Shop\Order;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A new order with no items, so its total is zero until items are added (`total_price` is the sum
 * of its items).
 *
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    protected $model = Order::class;

    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'number' => sprintf('OR-%06d', $this->faker->unique()->numberBetween(1, 999_999)),
            'total_price' => 0,
            'status' => OrderStatus::New,
            'shipping_price' => 0,
            'shipping_method' => 'free',
        ];
    }
}
