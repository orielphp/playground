import { expect, it } from 'vitest';
import manifest from '../../package.json';
import { dedupe } from '../../vite.dedupe';

const declared = Object.keys({
    ...manifest.dependencies,
    ...manifest.devDependencies,
});

// The build resolves a linked renderer's bare imports from the sibling checkout unless the app
// declares them and Vite dedupes them: chart.js builds only through the renderer's own install.
it('declares chart.js and dedupes only packages the app declares', () => {
    expect(dedupe).toContain('chart.js');
    expect(declared).toContain('chart.js');
    expect(dedupe.filter((name) => !declared.includes(name))).toEqual([]);
});
