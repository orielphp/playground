<?php

declare(strict_types=1);

use Tests\Support\AxeIncompleteGate;

/*
 * The refuse-to-narrow guard on `bin/build-axe-ledger.php`.
 *
 * `storage/framework/testing/axe-gate.jsonl` holds the LAST run only, so
 * regenerating the ledger after a single-mode pass rewrites a two-mode
 * measurement as a one-mode one. Every node-hit count halves while the finding
 * SET stays identical, so the loss is invisible in the diff's shape and has to
 * be caught on the scan count. Elected as the XS half of the twelfth election's
 * bimodal ledger item; the S half (accumulating across runs) stays filed.
 */

function ledgerFixture(string $intro): string
{
    $path = tempnam(sys_get_temp_dir(), 'axe-ledger-').'.md';
    file_put_contents($path, "# The axe `incomplete` ledger\n\n## The findings\n\n{$intro}\n");

    return $path;
}

it('reads the scan count a committed ledger records', function (): void {
    $path = ledgerFixture('Measured over 544 axe scans, 392 of which carried at least one needs-review finding.');

    expect(AxeIncompleteGate::recordedScans($path))->toBe(544);

    unlink($path);
});

it('reads no count from a ledger that states none, and from a file that is not there', function (): void {
    $path = ledgerFixture('This paragraph states no scan count at all.');

    expect(AxeIncompleteGate::recordedScans($path))->toBeNull()
        ->and(AxeIncompleteGate::recordedScans($path.'.absent'))->toBeNull();

    unlink($path);
});

it('refuses a regeneration that would replace a wider record with a narrower one', function (): void {
    $path = ledgerFixture('Measured over 544 axe scans, 392 of which carried at least one needs-review finding.');

    // The real failure this guard exists for: one mode where two were recorded.
    expect(AxeIncompleteGate::narrowsLedger($path, 278))->toBeTrue();

    unlink($path);
});

it('permits a re-run of the same modes and a widening, because equal is not narrower', function (): void {
    $path = ledgerFixture('Measured over 544 axe scans, 392 of which carried at least one needs-review finding.');

    expect(AxeIncompleteGate::narrowsLedger($path, 544))->toBeFalse()
        ->and(AxeIncompleteGate::narrowsLedger($path, 556))->toBeFalse();

    unlink($path);
});

it('permits a first write, because a ledger that does not exist yet cannot be narrowed', function (): void {
    expect(AxeIncompleteGate::narrowsLedger('/nonexistent/axe-incomplete-ledger.md', 1))->toBeFalse();
});

/*
 * The vacuity guard. Every assertion above would also pass against a
 * `narrowsLedger()` that always returned false, if the committed ledger stopped
 * carrying a parsable count — the refusal would then be silently unreachable in
 * production while the unit tests stayed green on their own fixtures. This
 * asserts the guard is live against the REAL file the builder writes.
 */
it('is live against the committed ledger rather than only against its fixtures', function (): void {
    $committed = __DIR__.'/../../docs/axe-incomplete-ledger.md';
    $recorded = AxeIncompleteGate::recordedScans($committed);

    expect($recorded)->toBeInt()
        ->and($recorded)->toBeGreaterThan(0)
        ->and(AxeIncompleteGate::narrowsLedger($committed, $recorded - 1))->toBeTrue();
});
