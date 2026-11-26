<?php

namespace Database\Factories\HR;

use App\Enums\HR\TaskPriority;
use App\Enums\HR\TaskStatus;
use App\Models\HR\Project;
use App\Models\HR\Task;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Task> */
class TaskFactory extends Factory
{
    protected $model = Task::class;

    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'title' => rtrim($this->faker->sentence(4), '.'),
            'status' => TaskStatus::Backlog,
            'priority' => TaskPriority::Medium,
            'estimated_hours' => $this->faker->randomFloat(1, 1, 40),
            'actual_hours' => 0,
            'due_date' => now()->addWeeks(2)->toDateString(),
            'labels' => ['feature'],
            'sort' => 0,
        ];
    }
}
