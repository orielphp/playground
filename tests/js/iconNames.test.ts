/// <reference types="node" />
import { readdirSync, readFileSync } from 'node:fs';
import path from 'node:path';
import { resolveIcon } from '@orielphp/vue3';
import { expect, it, vi } from 'vitest';

// app.ts boots Inertia on import; only its icon registration is under test.
vi.mock('@inertiajs/vue3', async (original) => ({
    ...(await original<object>()),
    createInertiaApp: vi.fn(),
}));

/** Every PHP file under app/. */
function phpFiles(directory: string): string[] {
    return readdirSync(directory, { withFileTypes: true }).flatMap((entry) => {
        const full = path.join(directory, entry.name);

        return entry.isDirectory()
            ? phpFiles(full)
            : full.endsWith('.php')
              ? [full]
              : [];
    });
}

// The builders that take an icon name, the navigation static, and the match arms of an enum's
// getIcon(). A name given through a variable is not seen: this is the literal sites.
const CALLS =
    /->(icon|descriptionIcon|prefixIcon|suffixIcon|hintIcon|modalIcon|emptyStateIcon|onIcon|offIcon)\(\s*'([a-z0-9-]+)'/g;
const NAVIGATION = /\$navigationIcon\s*=\s*'([a-z0-9-]+)'/g;
const ENUM_ARMS = /function getIcon\(\)[\s\S]*?\n    }/;

function namesIn(source: string): string[] {
    const names = [...source.matchAll(CALLS)].map((match) => match[2]!);

    names.push(...[...source.matchAll(NAVIGATION)].map((match) => match[1]!));
    names.push(
        ...[
            ...(ENUM_ARMS.exec(source)?.[0] ?? '').matchAll(
                /=>\s*'([a-z0-9-]+)'/g,
            ),
        ].map((match) => match[1]!),
    );

    return names;
}

// An unregistered name draws no glyph, silently outside the dev console: the renderer's registry is
// a small curated set and the host registers the rest in app.ts.
it("registers every icon name the playground's PHP names", async () => {
    const used = new Map<string, string>();

    for (const file of phpFiles(
        path.resolve(import.meta.dirname, '../../app'),
    )) {
        for (const name of namesIn(readFileSync(file, 'utf8'))) {
            used.set(name, path.relative(process.cwd(), file));
        }
    }

    await import('@/app');

    expect(used.size).toBeGreaterThan(50);
    expect([...used].filter(([name]) => resolveIcon(name) === null)).toEqual(
        [],
    );
});

it('sees a name registered nowhere, so the walk above is not vacuous', () => {
    expect(namesIn("Action::make('x')->icon('not-a-real-glyph')")).toEqual([
        'not-a-real-glyph',
    ]);
    expect(resolveIcon('not-a-real-glyph')).toBeNull();
});
