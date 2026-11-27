<?php

namespace Database\Factories\Blog;

use App\Models\Blog\Author;
use App\Models\Blog\Post;
use App\Models\Blog\PostCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Post> */
class PostFactory extends Factory
{
    protected $model = Post::class;

    public function definition(): array
    {
        $title = rtrim($this->faker->sentence(4), '.');

        return [
            'author_id' => Author::factory(),
            'post_category_id' => PostCategory::factory(),
            'title' => $title,
            'slug' => Str::slug($title).'-'.$this->faker->unique()->randomNumber(5),
            'content' => '<p>'.$this->faker->paragraph().'</p>',
            'published_at' => now()->subDays($this->faker->numberBetween(1, 90)),
            'tags' => ['Laravel'],
        ];
    }

    public function draft(): static
    {
        return $this->state(['published_at' => null]);
    }
}
