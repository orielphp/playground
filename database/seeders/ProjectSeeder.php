<?php

namespace Database\Seeders;

use App\Models\Project;
use App\Models\User;
use Faker\Generator;
use Illuminate\Database\Seeder;

class ProjectSeeder extends Seeder
{
    /**
     * A stable, searchable set of demo projects for the ADR-0029 resource
     * screens. Feature tests never touch this seeder; they build their own
     * state with RefreshDatabase and the factory.
     */
    public function run(): void
    {
        $faker = app(Generator::class);
        $faker->seed(2029);

        // The owner is deliberately a late user, outside the optionsLimit(5)
        // preload, so the edit page demonstrates the ADR-0031 D5 edit-value
        // whereIn fallback on real data.
        Project::factory()->create([
            'name' => 'Wire protocol v2',
            'status' => 'active',
            'due_date' => now()->addMonth()->format('Y-m-d'),
            'tags' => ['sdui', 'wire'],
            'stack' => ['laravel', 'vue'],
            'owner_id' => User::query()->latest('id')->value('id'),
        ]);

        Project::factory()->create([
            'name' => 'Renderer audit',
            'status' => 'planned',
            'due_date' => now()->addMonths(2)->format('Y-m-d'),
            'tags' => ['vue'],
        ]);

        Project::factory()->count(10)->create();
    }
}
