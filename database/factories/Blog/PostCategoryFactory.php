<?php

namespace Database\Factories\Blog;

use App\Models\Blog\PostCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<PostCategory> */
class PostCategoryFactory extends Factory
{
    protected $model = PostCategory::class;

    public function definition(): array
    {
        $name = Str::ucfirst(implode(' ', (array) $this->faker->unique()->words(3)));

        return [
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => '<p>'.$this->faker->sentence().'</p>',
            'is_visible' => true,
        ];
    }
}
