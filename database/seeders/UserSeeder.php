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
     * Seed roughly fifty users with a realistic name and email spread, a role
     * mix, and creation dates scattered across the last several months.
     *
     * The Faker generator that the factory uses is seeded up front so the demo
     * data is stable from run to run. Feature tests never touch this seeder;
     * they build their own state with RefreshDatabase and factories.
     */
    public function run(): void
    {
        // The factory resolves the container's singleton generator, so seeding
        // that same instance is what makes the generated set deterministic.
        $faker = app(Generator::class);
        $faker->seed(2026);

        // Three fixed teams back the ADR-0030 relationship filter demo; users
        // spread across them deterministically, with every fifth user left
        // unassigned so the filter genuinely narrows.
        $teams = collect(['Platform', 'Design', 'Support'])
            ->map(fn (string $name): Team => Team::create(['name' => $name]));

        // A few fixed, easily searchable accounts for demos and manual checks.
        $fixed = [
            // The ADR-0040 S2 demo record: the users table refuses to select
            // this one, so it renders no checkbox and stays out of a
            // select-all resolution too.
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
            // A deterministic verification mix (every third user unverified)
            // exercises the nullable ternary's three states, and a team spread
            // with every fifth user unassigned exercises the relationship
            // filter (ADR-0030 demo).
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
