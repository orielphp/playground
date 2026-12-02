<?php

namespace Database\Seeders;

use Carbon\CarbonImmutable;
use Faker\Factory as FakerFactory;
use Faker\Generator;
use LogicException;

/**
 * What the playground's seeders share to draw the same rows on every run: a faker seeded from the
 * process wide mt_rand engine, typed draws that consume it exactly as faker's own do, and the
 * formats the rows are written in. Each seeder passes its own seed, so its stream is its own.
 */
trait SeedsDeterministically
{
    private Generator $faker;

    private function seedFaker(int $seed): void
    {
        // Faker draws from the process wide mt_rand engine, and every Faker\Generator calls mt_srand() when
        // destroyed: free any unreachable one now, or the collector may free it mid-seed and scramble the data.
        gc_collect_cycles();
        $this->faker = FakerFactory::create('en_US');
        $this->faker->seed($seed);
    }

    /**
     * One of the items, drawn exactly as faker's randomElement() draws it (one mt_rand over the
     * indexes), so the seeded rows are unchanged, but typed.
     *
     * @template T
     *
     * @param  array<T>  $items
     * @return T
     */
    private function pick(array $items): mixed
    {
        if ($items === []) {
            throw new LogicException('Nothing to pick from.');
        }

        return $items[array_keys($items)[$this->faker->numberBetween(0, count($items) - 1)]];
    }

    /**
     * @template TKey of array-key
     *
     * @param  array<TKey, int>  $weights
     * @return TKey
     */
    private function weighted(array $weights): int|string
    {
        $draw = $this->faker->numberBetween(1, array_sum($weights));

        foreach ($weights as $value => $weight) {
            if (($draw -= $weight) <= 0) {
                return $value;
            }
        }

        throw new LogicException('No positive weight to draw from.');
    }

    private function money(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    private function at(CarbonImmutable $at): string
    {
        return $at->format('Y-m-d H:i:s');
    }
}
