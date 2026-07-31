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
            // ADR-0034 demo columns. budget is nullable one row in five so the
            // Average demonstrably skips holes rather than reading them as zero,
            // and the colours include #ffffff and #0a0a0a on purpose: those are
            // the two the swatch ring exists for.
            'budget' => $this->faker->boolean(80) ? $this->faker->numberBetween(2, 240) * 500 : null,
            'colour' => $this->faker->randomElement(['#2563eb', '#f59e0b', '#16a34a', '#dc2626', '#ffffff', '#0a0a0a']),
            // The jsonPath() demo attribute: a class-cast (AsArrayObject) JSON
            // column, so `metadata.region` needs the author's declaration
            // rather than the cast inference to sort or search.
            'metadata' => [
                'region' => $this->faker->randomElement(['eu-west', 'us-east', 'ap-south']),
                'source' => 'seed',
                // ADR-0049: a MINOR-UNIT figure, so money(divideBy: 100) has
                // something real to convert. It lives here rather than in a new
                // column because the demo needs a second, differently-currencied
                // money column and `budget` is already taken; a duplicate column
                // key is refused outright (ADR-0034 amendment 2).
                'retainer_cents' => $this->faker->numberBetween(45_000, 950_000),
            ],
        ];
    }
}
