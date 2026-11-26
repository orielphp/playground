<?php

declare(strict_types=1);

/*
 * Regenerates docs/axe-incomplete-ledger.md from a recorded browser-suite run. Moderate and minor
 * needs-review findings do not fail the suite, but they are not dropped: this writes them, with
 * every gated finding, into a committed file, so what axe cannot decide about this application
 * stays visible and diffable.
 */

require __DIR__.'/../vendor/autoload.php';

use App\Support\AxeGateRecorder;
use Tests\Support\AxeIncompleteGate;

$ledgers = AxeGateRecorder::ledgers();

if ($ledgers === []) {
    fwrite(STDERR, 'No axe ledger at '.AxeGateRecorder::directory()."/axe-gate*.jsonl. Run `composer test:browser` first.\n");

    exit(1);
}

// The committed ledger counts both modes, so it is built from exactly one light run beside one
// dark run, and anything else is refused rather than counted: a single mode would replace a
// two-mode count with a narrower one of the same shape.
$refuse = static function (string $message): never {
    fwrite(STDERR, $message."\nRun `composer test:browser`, which runs the suite light and then dark, then build again.\n");

    exit(1);
};

$unmoded = array_values(array_filter($ledgers, static fn (string $ledger): bool => AxeGateRecorder::modeOf($ledger) === null));

if ($unmoded !== []) {
    $refuse('These axe ledgers carry no mode, so they cannot be counted as a light or a dark run: '.implode(', ', array_map('basename', $unmoded)).'.');
}

$byRun = [];

foreach ($ledgers as $ledger) {
    $byRun[AxeGateRecorder::runOf($ledger)][] = $ledger;
}

foreach ($byRun as $run => $runLedgers) {
    $modes = AxeGateRecorder::modesIn($runLedgers);

    if (count($modes) > 1) {
        $refuse("The axe run {$run} carries more than one mode (".implode(', ', array_map(static fn (?string $m): string => $m ?? 'none', $modes)).').');
    }
}

$records = [];
$perMode = [];

foreach (['light', 'dark'] as $mode) {
    $modeLedgers = array_values(array_filter($ledgers, static fn (string $ledger): bool => AxeGateRecorder::modeOf($ledger) === $mode));
    $runs = array_values(array_unique(array_map(AxeGateRecorder::runOf(...), $modeLedgers)));

    if ($runs === []) {
        $refuse("The axe ledgers hold no {$mode} run.");
    }

    if (count($runs) > 1) {
        $refuse("The axe ledgers hold more than one run of the {$mode} mode (".implode(', ', $runs).').');
    }

    $modeRecords = AxeIncompleteGate::readAll($modeLedgers);
    $perMode[$mode] = count($modeRecords);
    $records = [...$records, ...$modeRecords];
}

$stray = array_diff(AxeGateRecorder::modesIn($ledgers), ['light', 'dark']);

if ($stray !== []) {
    $refuse('The axe ledgers carry a mode other than light and dark ('.implode(', ', $stray).').');
}

$findings = AxeIncompleteGate::findings($records);

$normaliseUrl = static fn (string $url): string => (string) preg_replace('#/\d+#', '/{id}', explode('?', $url)[0]);

$groups = [];

foreach ($findings as $finding) {
    // One row per covering exception, so two entries on one rule and messageKey each show their own count.
    $cover = null;

    foreach (AxeIncompleteGate::exceptions() as $exception) {
        if (AxeIncompleteGate::covers($exception, $finding)) {
            $cover = $exception['id'];

            break;
        }
    }

    $key = $finding['rule'].'|'.$finding['impact'].'|'.$finding['messageKey'].'|'.$cover;

    $groups[$key] ??= [
        'cover' => $cover,
        'rule' => $finding['rule'],
        'impact' => $finding['impact'],
        'messageKey' => $finding['messageKey'],
        'message' => $finding['message'],
        'hits' => 0,
        'urls' => [],
        'themes' => [],
        'html' => [],
    ];

    $groups[$key]['hits']++;
    $groups[$key]['urls'][$normaliseUrl((string) $finding['url'])] = true;
    $groups[$key]['themes'][(string) $finding['theme']] = true;
    $groups[$key]['html'][mb_substr((string) $finding['html'], 0, 90)] = true;
}

$rank = ['critical' => 0, 'serious' => 1, 'moderate' => 2, 'minor' => 3];

uasort($groups, static fn (array $a, array $b): int => [$rank[$a['impact']] ?? 9, -$a['hits']] <=> [$rank[$b['impact']] ?? 9, -$b['hits']]);

$rows = ['| impact | rule | messageKey | node-hits | surfaces | themes | gated | disposition |',
    '| ------ | ---- | ---------- | --------: | -------: | ------ | ----- | ----------- |'];

foreach ($groups as $group) {
    $gated = in_array($group['impact'], ['critical', 'serious'], true);
    $disposition = $group['cover'] ?? ($gated ? 'GATED — fails the suite' : 'recorded only');

    $rows[] = sprintf(
        '| %s | `%s` | `%s` | %d | %d | %s | %s | %s |',
        $group['impact'],
        $group['rule'],
        $group['messageKey'],
        $group['hits'],
        count($group['urls']),
        implode('+', array_keys($group['themes'])),
        $gated ? 'yes' : 'no',
        $disposition,
    );
}

$scans = count($records);
$split = "{$perMode['light']} light, {$perMode['dark']} dark";
$withFindings = count(array_filter($records, static fn (array $r): bool => ($r['incomplete'] ?? []) !== []));
$generated = implode("\n", $rows);

$body = <<<MD
<!-- Generated by bin/build-axe-ledger.php from a recorded browser-suite run. Do not edit by hand. -->

Measured over {$scans} axe scans ({$split}), {$withFindings} of which carried at least one needs-review finding.

{$generated}

MD;

$file = getenv('ORIEL_AXE_LEDGER') ?: __DIR__.'/../docs/axe-incomplete-ledger.md';

if (AxeIncompleteGate::narrowsLedger($file, $scans) && in_array('--accept-narrowing', $argv, true)) {
    fwrite(STDERR, 'ACCEPTING A NARROWER LEDGER: '.AxeIncompleteGate::recordedScans($file)." scans replaced by {$scans} ({$split}), passed --accept-narrowing.\n");
} elseif (AxeIncompleteGate::narrowsLedger($file, $scans)) {
    $recorded = AxeIncompleteGate::recordedScans($file);

    fwrite(STDERR, <<<TXT
    Refusing to narrow the ledger: the committed record covers {$recorded} scans and these runs cover {$scans} ({$split}).

    Regenerating from fewer scans than the committed record rewrites the measurement as a
    narrower one, every node-hit count dropping while the finding SET stays identical, which is
    why the loss does not show up in the diff's shape.

    Regenerate after a whole light run and a whole dark run.

    If browser tests were deleted on purpose and these runs are one whole light run and one whole dark run, accept the lower count with `composer axe:ledger -- --accept-narrowing`.

    TXT);

    exit(1);
}

$existing = is_file($file) ? file_get_contents($file) : '';
$marker = '## The findings';

$head = str_contains((string) $existing, $marker)
    ? substr((string) $existing, 0, strpos((string) $existing, $marker) + strlen($marker))
    : "# The axe `incomplete` ledger\n\n".$marker;

file_put_contents($file, $head."\n\n".$body);

echo "Wrote {$file}: ".count($groups)." distinct findings over {$scans} scans ({$split}).\n";

exit(0);
