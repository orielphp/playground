<?php

namespace Database\Factories\Shop;

use App\Models\Shop\Product;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Product> */
class ProductFactory extends Factory
{
    protected $model = Product::class;

    public function definition(): array
    {
        $name = Str::ucfirst(implode(' ', (array) $this->faker->unique()->words(2)));
        $price = $this->faker->numberBetween(1000, 50000) / 100;

        return [
            'name' => $name,
            'slug' => Str::slug($name),
            'sku' => $this->faker->unique()->ean8(),
            'barcode' => $this->faker->unique()->ean13(),
            'description' => '<p>'.$this->faker->paragraph().'</p>',
            'qty' => $this->faker->numberBetween(20, 100),
            'security_stock' => $this->faker->numberBetween(1, 10),
            'is_visible' => true,
            'price' => $price,
            'old_price' => round($price * 1.2, 2),
            'cost' => round($price * 0.6, 2),
            'type' => 'deliverable',
            'requires_shipping' => true,
            'published_at' => now()->subMonth(),
        ];
    }
}
