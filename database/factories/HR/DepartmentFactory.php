<?php

namespace Database\Factories\HR;

use App\Models\HR\Department;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Department> */
class DepartmentFactory extends Factory
{
    protected $model = Department::class;

    public function definition(): array
    {
        $name = $this->faker->unique()->company().' Team';

        return [
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => $this->faker->sentence(),
            'budget' => $this->faker->randomFloat(2, 50000, 500000),
            'headcount_limit' => $this->faker->numberBetween(5, 30),
            'color' => $this->faker->hexColor(),
            'is_active' => true,
        ];
    }
}
