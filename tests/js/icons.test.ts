import { resolveIcon } from '@orielphp/vue3';
import { expect, it, vi } from 'vitest';

// app.ts boots Inertia on import; only its icon registration is under test.
vi.mock('@inertiajs/vue3', async (original) => ({
    ...(await original<object>()),
    createInertiaApp: vi.fn(),
}));

// The names the server sends from the call route page and the profile builder's picker. An
// unregistered name draws no glyph.
it.each(['lock', 'pin', 'star', 'archive', 'image'])(
    'draws the %s icon the server names',
    async (name) => {
        await import('@/app');

        expect(resolveIcon(name)).not.toBeNull();
    },
);
