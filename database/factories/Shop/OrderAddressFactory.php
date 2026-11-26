<?php

namespace Database\Factories\Shop;

use App\Enums\CountryCode;
use App\Models\Shop\Order;
use App\Models\Shop\OrderAddress;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<OrderAddress> */
class OrderAddressFactory extends Factory
{
    protected $model = OrderAddress::class;

    public function definition(): array
    {
        return [
            'addressable_type' => Order::class,
            'addressable_id' => Order::factory(),
            'country' => $this->faker->randomElement(CountryCode::cases()),
            'street' => $this->faker->streetAddress(),
            'city' => $this->faker->city(),
            'zip' => $this->faker->postcode(),
        ];
    }
}
