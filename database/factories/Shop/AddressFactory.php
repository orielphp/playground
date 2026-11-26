<?php

namespace Database\Factories\Shop;

use App\Enums\CountryCode;
use App\Models\Shop\Address;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Address> */
class AddressFactory extends Factory
{
    protected $model = Address::class;

    public function definition(): array
    {
        return [
            'country' => $this->faker->randomElement(CountryCode::cases())->value,
            'street' => $this->faker->streetAddress(),
            'city' => $this->faker->city(),
            'zip' => $this->faker->postcode(),
        ];
    }
}
