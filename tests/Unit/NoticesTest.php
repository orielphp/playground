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

it('carries the shadcn-vue MIT notice', function (): void {
    expect(file_get_contents(dirname(__DIR__, 2).'/NOTICES.md'))
        ->toContain('Copyright (c) 2023 unovue')
        ->toContain('Permission is hereby granted, free of charge');
});
