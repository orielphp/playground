<?php

namespace Database\Factories\Blog;

use App\Models\Blog\Author;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Author> */
class AuthorFactory extends Factory
{
    protected $model = Author::class;

    public function definition(): array
    {
        return [
            'name' => $this->faker->name(),
            'email' => $this->faker->unique()->safeEmail(),
            'bio' => '<p>'.$this->faker->paragraph().'</p>',
            'github_handle' => $this->faker->userName(),
            'twitter_handle' => $this->faker->userName(),
        ];
    }
}
