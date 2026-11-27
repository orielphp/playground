<?php

namespace Database\Seeders;

use App\Models\Team;
use App\Models\User;
use Faker\Generator;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    /**
     * About fifty users with a realistic name and email spread, a role mix, and creation dates
     * across the last several months. Faker is seeded up front so the demo data is stable between
     * runs. Feature tests never use this seeder.
     */
    public function run(): void
    {
        // The factory resolves the container's singleton generator, so seeding
        // that same instance is what makes the generated set deterministic.
        $faker = app(Generator::class);
        $faker->seed(2026);

        // Three fixed teams back the relationship filter; users spread across them
        // deterministically, every fifth left unassigned so the filter narrows.
        $teams = collect(['Platform', 'Design', 'Support'])
            ->map(fn (string $name): Team => Team::create(['name' => $name]))
            ->all();

        // A few fixed, easily searchable accounts for demos and manual checks.
        $fixed = [
            // The unselectable record: the users table renders it no checkbox and keeps it out of
            // a select-all resolution.
            ['name' => 'Olive Owner', 'email' => 'owner@example.com', 'role' => 'admin', 'months' => 12, 'subscribed' => true],
            ['name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'role' => 'admin', 'months' => 9, 'subscribed' => true],
            ['name' => 'Grace Hopper', 'email' => 'grace@example.com', 'role' => 'admin', 'months' => 6, 'subscribed' => false],
            ['name' => 'Alan Turing', 'email' => 'alan@example.com', 'role' => 'member', 'months' => 3, 'subscribed' => true],
        ];

        foreach ($fixed as $person) {
            User::factory()->create([
                'name' => $person['name'],
                'email' => $person['email'],
                'role' => $person['role'],
                'subscribed' => $person['subscribed'],
                'team_id' => $teams[0]->id,
                'created_at' => now()->subMonths($person['months'])->subDays($faker->numberBetween(0, 27)),
            ]);
        }

        // The remainder: exactly one in five is an admin (a deterministic
        // sequence, so the mix does not drift with faker's draw order), with
        // creation dates spread across the last nine months.
        User::factory()
            ->count(47)
            ->state(new Sequence(
                ['role' => 'admin'],
                ['role' => 'member'],
                ['role' => 'member'],
                ['role' => 'member'],
                ['role' => 'member'],
            ))
            // Every third user unverified exercises the nullable ternary's three states; every
            // fifth unassigned exercises the relationship filter.
            ->state(new Sequence(
                [],
                [],
                ['email_verified_at' => null],
            ))
            ->state(new Sequence(
                fn (Sequence $sequence): array => ['team_id' => $sequence->index % 5 === 4 ? null : $teams[$sequence->index % 3]->id],
            ))
            ->state(fn (): array => [
                'created_at' => $faker->dateTimeBetween('-9 months', 'now'),
            ])
            ->create();
    }
}
