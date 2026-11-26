<?php

namespace Database\Factories\Shop;

use App\Models\Shop\ProductCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<ProductCategory> */
class ProductCategoryFactory extends Factory
{
    protected $model = ProductCategory::class;

    public function definition(): array
    {
        $name = Str::ucfirst(implode(' ', (array) $this->faker->unique()->words(2)));

        return [
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => '<p>'.$this->faker->sentence().'</p>',
            'is_visible' => true,
            'color' => $this->faker->hexColor(),
        ];
    }
}
