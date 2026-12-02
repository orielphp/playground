import { createDefaultRegistry } from '@orielphp/vue3';
import { mount } from '@vue/test-utils';
import { expect, it, vi } from 'vitest';

// app.ts boots Inertia on import; only its icon registration is under test.
vi.mock('@inertiajs/vue3', async (original) => ({
    ...(await original<object>()),
    createInertiaApp: vi.fn(),
}));

it("draws the project owner entry's user icon, which app.ts registers", async () => {
    await import('@/app');

    // The props ProjectResource's owner entry sends; copyable() may draw a second svg, so every
    // svg's lucide class is read.
    const entry = mount(createDefaultRegistry().resolve('text-entry')!, {
        props: {
            label: 'Owner',
            value: 'Ada Lovelace',
            icon: 'user',
            copyable: true,
            copyMessage: 'Owner name copied',
        },
    });

    expect(entry.text()).toContain('Ada Lovelace');
    expect(entry.findAll('svg').flatMap((svg) => svg.classes())).toContain(
        'lucide-user',
    );
});
