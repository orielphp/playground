<?php

namespace App\Support;

/**
 * The technology catalogue behind the ADR-0031 stack demo: the form's static
 * options carry the popular subset (shown while the search box is empty), the
 * options endpoint searches the full catalogue, and the FormRequest's in:
 * rule validates against the same full set — the security stance pinned: the
 * endpoint offers, the FormRequest decides.
 */
final class StackOptions
{
    /** @var array<string, string> */
    public const array POPULAR = [
        'laravel' => 'Laravel',
        'vue' => 'Vue',
        'inertia' => 'Inertia',
        'tailwind' => 'Tailwind CSS',
        'pest' => 'Pest',
    ];

    /** @var array<string, string> */
    public const array ALL = self::POPULAR + [
        'react' => 'React',
        'svelte' => 'Svelte',
        'alpine' => 'Alpine.js',
        'livewire' => 'Livewire',
        'filament' => 'Filament',
        'redis' => 'Redis',
        'postgres' => 'PostgreSQL',
        'mysql' => 'MySQL',
        'sqlite' => 'SQLite',
        'horizon' => 'Horizon',
        'octane' => 'Octane',
        'reverb' => 'Reverb',
        'typescript' => 'TypeScript',
        'vite' => 'Vite',
        'playwright' => 'Playwright',
    ];

    /**
     * The full catalogue filtered by a case-insensitive label match, as the
     * ADR-0006 pairs encoding.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function search(string $term): array
    {
        $pairs = [];

        foreach (self::ALL as $value => $label) {
            if ($term === '' || stripos($label, $term) !== false) {
                $pairs[] = ['value' => $value, 'label' => $label];
            }
        }

        return $pairs;
    }
}
