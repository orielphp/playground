<?php

declare(strict_types=1);

$dependencies = array_keys(json_decode(
    file_get_contents(dirname(__DIR__, 2).'/package.json'),
    true,
    flags: JSON_THROW_ON_ERROR,
)['dependencies']);

function noticesRows(): array
{
    return array_filter(
        explode("\n", file_get_contents(dirname(__DIR__, 2).'/NOTICES.md')),
        static fn (string $line): bool => str_starts_with($line, '|'),
    );
}

it('lists every npm dependency as a table row', function (string $name): void {
    $listed = array_filter(noticesRows(), static fn (string $row): bool => str_contains($row, "`{$name}`"));

    expect($listed)->not->toBeEmpty();
})->with($dependencies);

it('states the version package-lock.json installs for each npm row', function (): void {
    $installed = json_decode(file_get_contents(dirname(__DIR__, 2).'/package-lock.json'), true, flags: JSON_THROW_ON_ERROR)['packages'];
    $stale = [];

    foreach (noticesRows() as $row) {
        [, $name, $version] = array_map(static fn (string $cell): string => trim($cell, ' `'), explode('|', $row));

        $current = $installed["node_modules/{$name}"]['version'] ?? null;

        // The linked renderer has no registry version, and the header rows name no package.
        if ($current !== null && $current !== $version) {
            $stale[$name] = "notices {$version}, installed {$current}";
        }
    }

    expect($stale)->toBe([]);
});

it('carries the shadcn-vue MIT notice', function (): void {
    expect(file_get_contents(dirname(__DIR__, 2).'/NOTICES.md'))
        ->toContain('Copyright (c) 2023 unovue')
        ->toContain('Permission is hereby granted, free of charge');
});
