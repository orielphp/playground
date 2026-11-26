<?php

namespace Database\Factories;

use App\Models\Comment;
use App\Models\Shop\Customer;
use App\Models\Shop\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Comment> */
class CommentFactory extends Factory
{
    protected $model = Comment::class;

    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'commentable_type' => Product::class,
            'commentable_id' => Product::factory(),
            'title' => $this->faker->sentence(4),
            'content' => '<p>'.$this->faker->paragraph().'</p>',
            'is_visible' => true,
        ];
    }
}
