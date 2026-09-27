<?php

declare(strict_types=1);

/*
 * The needs-review gate's whole-run half. `tests/Pest.php` fails a test when axe raises a gated
 * needs-review finding no documented exception covers. It cannot see an exception whose shape has
 * already gone, which then excuses nothing and widens what a future finding could hide behind;
 * only a whole run can, so that is checked here, after the suite.
 *
 * Run by `composer test:browser`. A partial run is refused, because "no finding matched this
 * exception" means nothing if most of the suite never ran.
 */

require __DIR__.'/../vendor/autoload.php';

use Tests\Support\AxeIncompleteGate;

$path = __DIR__.'/../storage/framework/testing/axe-gate.jsonl';

if (! is_file($path)) {
    fwrite(STDERR, "The axe ledger is missing: {$path}\n"
        ."The browser suite records it, so either the suite did not run or the page-side recorder in\n"
        ."resources/views/app.blade.php stopped posting. Do not treat this as a pass.\n");

    exit(1);
}

$records = AxeIncompleteGate::read($path);
$scans = count($records);

// A floor rather than an exact count: the suite's scan count moves whenever a
// test is added. It only has to be high enough that a single-file run cannot
// silently satisfy the vacuity check.
$floor = 200;

if ($scans < $floor) {
    fwrite(STDERR, "The axe ledger holds {$scans} scans, below the {$floor} a full browser suite produces.\n"
        ."Exception vacuity can only be judged over a whole run, so this is refused rather than passed.\n"
        ."Run `composer test:browser`, not a single file.\n");

    exit(1);
}

// The floor cannot tell a short suite from a ledger that lost its head: one once held 240 scans
// with every record before the 31st file gone. Every scanning file must have left evidence.
$missing = AxeIncompleteGate::unevidencedFiles($path, AxeIncompleteGate::scanningFiles(__DIR__.'/../tests/Browser'));

if ($missing !== []) {
    fwrite(STDERR, "The axe ledger holds {$scans} scans but NONE from these browser test files, which scan:\n\n");

    foreach ($missing as $file) {
        fwrite(STDERR, "  - {$file}\n");
    }

    fwrite(STDERR, "\nThat is lost evidence, not fewer findings, so it is refused rather than passed. The usual\n"
        ."cause is a second process writing the ledger mid-run, or a run that stopped early.\n");

    exit(1);
}

$dead = AxeIncompleteGate::deadExceptions($records);

if ($dead !== []) {
    fwrite(STDERR, "These documented axe exceptions matched NOTHING across {$scans} scans:\n\n");

    foreach ($dead as $id) {
        fwrite(STDERR, "  - {$id}\n");
    }

    fwrite(STDERR, "\nAn exception that excuses nothing is not harmless: it stays available to excuse a\n"
        ."future finding that nobody has looked at. The shape it described has gone, so remove the\n"
        ."entry from Tests\\Support\\AxeIncompleteGate::exceptions().\n");

    exit(1);
}

$count = count(AxeIncompleteGate::exceptions());

echo "axe needs-review gate: {$count} documented exceptions, all still matching, over {$scans} scans.\n";

exit(0);
