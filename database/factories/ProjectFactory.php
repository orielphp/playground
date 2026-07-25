<?php

namespace Database\Factories;

use App\Models\Project;
use App\Support\StackOptions;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => Str::ucfirst(implode(' ', (array) $this->faker->unique()->words(3))),
            'status' => $this->faker->randomElement(['planned', 'active', 'done']),
            'due_date' => $this->faker->dateTimeBetween('now', '+6 months')->format('Y-m-d'),
            'description' => $this->faker->sentence(12),
            'tags' => $this->faker->randomElements(['sdui', 'laravel', 'vue', 'wire', 'demo', 'internal'], $this->faker->numberBetween(0, 3)),
            'stack' => $this->faker->randomElements(array_keys(StackOptions::POPULAR), $this->faker->numberBetween(0, 3)),
            // ADR-0033 editable-column demo columns.
            'is_featured' => $this->faker->boolean(30),
            'code' => strtoupper((string) $this->faker->unique()->bothify('??-###')),
        ];
    }
}
