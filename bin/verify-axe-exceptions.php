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

use App\Support\AxeGateRecorder;
use Tests\Support\AxeIncompleteGate;

$ledgers = AxeGateRecorder::ledgers();

if ($ledgers === []) {
    fwrite(STDERR, 'The axe ledger is missing: '.AxeGateRecorder::directory()."/axe-gate*.jsonl\n"
        ."The browser suite records it, so either the suite did not run or the page-side recorder in\n"
        ."resources/views/app.blade.php stopped posting. Do not treat this as a pass.\n");

    exit(1);
}

// A ledger with no mode predates the field, so it cannot be told for this mode's run or the other's.
$unmoded = array_values(array_filter($ledgers, static fn (string $ledger): bool => AxeGateRecorder::modeOf($ledger) === null));

if ($unmoded !== []) {
    fwrite(STDERR, "These axe ledgers carry no mode, so they cannot be judged as a light or a dark run:\n\n  - "
        .implode("\n  - ", array_map('basename', $unmoded))."\n\n"
        ."Run the whole browser suite again.\n");

    exit(1);
}

// `composer test:browser` leaves the light run beside the dark one, so this judges its own mode's.
$mode = AxeGateRecorder::mode();
$ledgers = array_values(array_filter($ledgers, static fn (string $ledger): bool => AxeGateRecorder::modeOf($ledger) === $mode));

if ($ledgers === []) {
    fwrite(STDERR, "No axe ledger of the {$mode} mode in ".AxeGateRecorder::directory().". Run the {$mode} browser suite first.\n");

    exit(1);
}

// Under --parallel each worker writes its own ledger and the run is their union. A run's first
// browser test clears every other run's ledgers, so two runs side by side are leftovers, and
// merging them would let a stale run's scans stand in for this one's.
$runs = array_values(array_unique(array_map(AxeGateRecorder::runOf(...), $ledgers)));

if (count($runs) > 1) {
    fwrite(STDERR, 'The axe ledgers hold more than one run ('.implode(', ', $runs)."):\n\n  - "
        .implode("\n  - ", array_map('basename', $ledgers))."\n\n"
        ."Merging them would judge this run on another's scans, so it is refused rather than passed.\n"
        ."Run the whole browser suite again.\n");

    exit(1);
}

// One run is one mode. A run whose lines disagree was written by two processes that each took
// it for their own, and its scans cannot all be this mode's.
$modes = AxeGateRecorder::modesIn($ledgers);

if (count($modes) > 1) {
    fwrite(STDERR, 'The axe ledgers of this run carry more than one mode ('.implode(', ', array_map(static fn (?string $m): string => $m ?? 'none', $modes))."), so its scans are not all one theme's.\n"
        ."Run the whole browser suite again.\n");

    exit(1);
}

$records = AxeIncompleteGate::readAll($ledgers);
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
$missing = AxeIncompleteGate::unevidencedFiles($ledgers, AxeIncompleteGate::scanningFiles(__DIR__.'/../tests/Browser'));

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
