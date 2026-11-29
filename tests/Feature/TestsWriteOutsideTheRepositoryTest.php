<?php

use Illuminate\Support\Facades\Storage;

/** Every place a test can write a file, so an upload, export, seeded image or session never lands in the working tree. */
function testWriteTargets(): array
{
    $local = collect(config('filesystems.disks'))
        ->filter(fn (array $disk): bool => $disk['driver'] === 'local')
        ->mapWithKeys(fn (array $disk, string $name): array => ["disk {$name}" => $disk['root']])
        ->all();

    return $local + [
        'faked public disk' => Storage::fake('public')->path(''),
        'session files' => config('session.files'),
        'compiled views' => config('view.compiled'),
        'log' => config('logging.channels.single.path'),
        'public folder' => public_path(),
        'served public disk' => realpath(public_path('storage')),
    ];
}

it('points every disk root, the fake disks and the session store the tests run with outside the repository', function () {
    $repository = realpath(base_path()).'/';

    foreach (testWriteTargets() as $target => $path) {
        expect(str_starts_with((string) $path, $repository))->toBeFalse("{$target} writes into the repository: {$path}");
    }

    // Positive control: every target is inside this process's own storage directory, so the check above is not passing on empty strings.
    expect(testWriteTargets())->each->toContain('/oriel-test-storage-');
});
