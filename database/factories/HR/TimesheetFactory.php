<?php

namespace Database\Factories\HR;

use App\Models\HR\Employee;
use App\Models\HR\Project;
use App\Models\HR\Timesheet;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A billable day's entry whose cost is its hours at its rate.
 *
 * @extends Factory<Timesheet>
 */
class TimesheetFactory extends Factory
{
    protected $model = Timesheet::class;

    public function definition(): array
    {
        $hours = [4, 6, 7.5, 8][$this->faker->numberBetween(0, 3)];
        $rate = $this->faker->randomFloat(2, 50, 200);

        return [
            'employee_id' => Employee::factory(),
            'project_id' => Project::factory(),
            'date' => now()->toDateString(),
            'hours' => $hours,
            'minutes' => 0,
            'is_billable' => true,
            'hourly_rate' => $rate,
            'total_cost' => round($hours * $rate, 2),
        ];
    }
}
