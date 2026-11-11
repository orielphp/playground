<?php

declare(strict_types=1);

/*
 * tests.yml balances the browser shards by the class timings in tests/.pest/shards.json. A class
 * missing there gets the median and a stale key weighs nothing, both silently, so the keys must
 * name exactly the browser test classes.
 */

it('keys shards.json by exactly the browser test classes', function (): void {
    $shards = json_decode((string) file_get_contents(base_path('tests/.pest/shards.json')), true, flags: JSON_THROW_ON_ERROR);
    $keys = array_keys($shards['timings']);

    $classes = array_map(
        static fn (string $file): string => 'Tests\\Browser\\'.basename($file, '.php'),
        glob(base_path('tests/Browser/*Test.php')) ?: [],
    );

    sort($keys);
    sort($classes);

    expect($classes)->not->toBeEmpty()
        ->and(array_values(array_diff($classes, $keys)))->toBe([], 'browser classes without a shards.json timing')
        ->and(array_values(array_diff($keys, $classes)))->toBe([], 'shards.json keys without a browser class');
});
