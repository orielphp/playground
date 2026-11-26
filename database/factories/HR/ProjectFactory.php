<?php

namespace Database\Factories\HR;

use App\Enums\HR\ProjectStatus;
use App\Enums\HR\TaskPriority;
use App\Models\HR\Department;
use App\Models\HR\Project;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * An active project started last month, with nothing logged against it yet.
 *
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    protected $model = Project::class;

    public function definition(): array
    {
        $name = $this->faker->unique()->company().' Rollout';

        return [
            'department_id' => Department::factory(),
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => $this->faker->paragraph(),
            'color' => $this->faker->hexColor(),
            'status' => ProjectStatus::Active,
            'priority' => TaskPriority::Medium,
            'budget' => $this->faker->randomFloat(2, 10000, 500000),
            'spent' => 0,
            'estimated_hours' => $this->faker->randomFloat(1, 100, 2000),
            'actual_hours' => 0,
            'start_date' => now()->subMonth()->toDateString(),
            'end_date' => now()->addMonths(6)->toDateString(),
            'plan' => [],
        ];
    }
}
