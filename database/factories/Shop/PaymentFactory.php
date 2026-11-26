<?php

namespace Database\Factories\Shop;

use App\Enums\CurrencyCode;
use App\Enums\PaymentMethod;
use App\Models\Shop\Order;
use App\Models\Shop\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Payment> */
class PaymentFactory extends Factory
{
    protected $model = Payment::class;

    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'reference' => sprintf('PAY-%08d', $this->faker->unique()->numberBetween(1, 99_999_999)),
            'provider' => 'stripe',
            'method' => PaymentMethod::CreditCard,
            // The whole order total by default, so a payment never exceeds what is owed.
            'amount' => fn (array $attributes): mixed => Order::query()->whereKey($attributes['order_id'])->value('total_price'),
            'currency' => CurrencyCode::Usd,
            'paid_at' => now(),
        ];
    }
}
