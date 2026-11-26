<?php

namespace Database\Factories\HR;

use App\Enums\HR\EmploymentType;
use App\Models\HR\Department;
use App\Models\HR\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A full time employee on a salary; the hourly types state their rate instead.
 *
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    protected $model = Employee::class;

    public function definition(): array
    {
        return [
            'department_id' => Department::factory(),
            'name' => $this->faker->name(),
            'email' => $this->faker->unique()->safeEmail(),
            'phone' => '(202) 555-01'.$this->faker->numberBetween(10, 99),
            'date_of_birth' => $this->faker->dateTimeBetween('-55 years', '-25 years')->format('Y-m-d'),
            'hire_date' => $this->faker->dateTimeBetween('-5 years', 'now')->format('Y-m-d'),
            'job_title' => $this->faker->jobTitle(),
            'employment_type' => EmploymentType::FullTime,
            'salary' => $this->faker->randomFloat(2, 40000, 180000),
            'hourly_rate' => null,
            'team_color' => $this->faker->hexColor(),
            'skills' => ['PHP', 'Laravel'],
            'metadata' => ['office' => 'Remote'],
            'is_active' => true,
        ];
    }

    public function hourly(EmploymentType $type = EmploymentType::Contractor): static
    {
        return $this->state(fn (): array => ['employment_type' => $type, 'salary' => null, 'hourly_rate' => $this->faker->randomFloat(2, 50, 200)]);
    }
}
