<?php

namespace Database\Factories;

use App\Models\Project;
use App\Models\Task;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Task>
 */
class TaskFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'title' => Str::ucfirst(implode(' ', (array) $this->faker->words(4))),
            'done' => $this->faker->boolean(35),
            'due_date' => $this->faker->boolean(70)
                ? $this->faker->dateTimeBetween('now', '+3 months')->format('Y-m-d')
                : null,
        ];
    }
}
