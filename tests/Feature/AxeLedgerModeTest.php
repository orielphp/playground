<?php

declare(strict_types=1);

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\Process;
use Tests\Support\AxeIncompleteGate;

/*
 * The mode on the axe ledger. `composer test:browser` runs the suite light and then dark into
 * the same directory, and the committed ledger counts both, so every record and marker carries
 * its mode. A run in one mode leaves the other mode's run alone, the verifier judges its own
 * mode's run only and refuses lines that disagree, and the builder accepts exactly one light
 * run beside one dark run, so a two-mode count can only be replaced by another two-mode count.
 * Real processes and temporary directories, through ORIEL_AXE_DIR.
 */

function modeDirectory(): string
{
    $directory = sys_get_temp_dir().'/axe-mode-'.getmypid().'-'.bin2hex(random_bytes(3));
    mkdir($directory);

    return $directory;
}

function removeModeDirectory(string $directory): void
{
    array_map('unlink', glob("{$directory}/*") ?: []);
    rmdir($directory);
}

/**
 * @param  array<string, string|false>  $env
 */
function modeProcess(string $directory, array $env, string $code): ProcessResult
{
    return Process::path(base_path())
        ->env(['ORIEL_AXE_DIR' => $directory, 'ORIEL_AXE_MODE' => false, 'PARATEST' => false, 'TEST_TOKEN' => false, 'UNIQUE_TEST_TOKEN' => false, 'ORIEL_AXE_RUN' => false, ...$env])
        ->run([PHP_BINARY, '-r', 'require "vendor/autoload.php"; use App\Support\AxeGateRecorder; '.$code]);
}

/**
 * @param  array<string, string|false>  $env
 */
function modeScript(string $directory, string $script, array $env = [], string ...$args): ProcessResult
{
    return Process::path(base_path())
        ->env(['ORIEL_AXE_DIR' => $directory, 'ORIEL_AXE_MODE' => false, ...$env])
        ->run([PHP_BINARY, $script, ...$args]);
}

/**
 * @param  list<array<string, mixed>>  $lines
 */
function writeModeLedger(string $path, array $lines, string $mode): void
{
    file_put_contents($path, implode('', array_map(
        static fn (array $line): string => json_encode($line + ['mode' => $mode], JSON_UNESCAPED_SLASHES)."\n",
        $lines,
    )));
}

/**
 * A whole run's lines: every scanning file evidenced past the floor, every exception matched.
 *
 * @return list<array<string, mixed>>
 */
function wholeRunLines(): array
{
    $lines = [];

    foreach (AxeIncompleteGate::scanningFiles(base_path('tests/Browser')) as $file) {
        $lines = [...$lines, ...array_fill(0, 5, ['url' => 'http://127.0.0.1/x', 'incomplete' => []]), ['marker' => 'test', 'name' => 'a test', 'class' => $file]];
    }

    foreach (AxeIncompleteGate::exceptions() as $exception) {
        $lines[] = [
            'url' => 'http://127.0.0.1/x',
            'modalOpen' => $exception['modalOpen'] ?? false,
            'incomplete' => [[
                'id' => $exception['rule'],
                'impact' => 'serious',
                'nodes' => [['html' => match ($exception['id']) {
                    'reka-names-a-tag-chip-with-its-own-text' => '<span data-reka-collection-item>',
                    'axe-cannot-judge-one-letter-initials-under-a-toast' => '<span data-slot="shell-user-initials">A</span>',
                    'axe-reads-a-stacked-label-as-text-around-a-row-link' => '<a href="/x/edit" data-slot="table-row-link">Jo Rau</a>',
                    default => '<div>',
                }, 'place' => $exception['place'] ?? null, 'checks' => [['messageKey' => $exception['messageKey'] === '-' ? null : $exception['messageKey']]]]],
            ]],
        ];
    }

    return [...$lines, ['marker' => 'test', 'name' => 'a test', 'class' => 'OrielActionsTest']];
}

/** @return list<string> */
function modesWritten(string $directory): array
{
    $modes = [];

    foreach (glob("{$directory}/axe-gate*.jsonl") ?: [] as $file) {
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $decoded = json_decode($line, true);
            $modes[] = (isset($decoded['marker']) ? 'marker ' : 'record ').($decoded['mode'] ?? 'none');
        }
    }

    return $modes;
}

it('stamps every record and every test marker with the mode the run scans in, light when none is set', function (string|false $mode, string $expected): void {
    $directory = modeDirectory();

    $result = modeProcess($directory, ['ORIEL_AXE_MODE' => $mode], 'AxeGateRecorder::startRun(); AxeGateRecorder::record(["url" => "x", "incomplete" => []]); AxeGateRecorder::marker("a test", "ATest");');
    $modes = modesWritten($directory);

    removeModeDirectory($directory);

    expect($result->exitCode())->toBe(0, $result->errorOutput())
        ->and($modes)->toBe(["record {$expected}", "marker {$expected}"]);
})->with([
    'unset' => [false, 'light'],
    'light' => ['light', 'light'],
    'dark' => ['dark', 'dark'],
]);

it('keeps the other mode\'s run when a run starts, and clears its own mode\'s earlier run and any unmoded ledger', function (): void {
    $directory = modeDirectory();
    writeModeLedger("{$directory}/axe-gate-r0-1_a.jsonl", [['n' => 0]], 'light');
    writeModeLedger("{$directory}/axe-gate-r9-1_a.jsonl", [['n' => 0]], 'dark');
    file_put_contents("{$directory}/axe-gate.jsonl", "{\"n\":0}\n");

    $result = modeProcess($directory, ['ORIEL_AXE_MODE' => 'dark', 'PARATEST' => '1', 'TEST_TOKEN' => '1', 'UNIQUE_TEST_TOKEN' => '1_b', 'ORIEL_AXE_RUN' => 'r1'], 'AxeGateRecorder::startRun(); AxeGateRecorder::record(["n" => 1]);');
    $left = array_map('basename', glob("{$directory}/axe-gate*.jsonl") ?: []);

    removeModeDirectory($directory);

    expect($result->exitCode())->toBe(0, $result->errorOutput())
        ->and($left)->toBe(['axe-gate-r0-1_a.jsonl', 'axe-gate-r1-1_b.jsonl']);
});

it('verifies each mode\'s run alone while the other mode\'s run sits beside it', function (string $mode): void {
    $directory = modeDirectory();
    writeModeLedger("{$directory}/axe-gate-r1-1_a.jsonl", wholeRunLines(), 'light');
    writeModeLedger("{$directory}/axe-gate-r2-1_a.jsonl", wholeRunLines(), 'dark');

    $verify = modeScript($directory, 'bin/verify-axe-exceptions.php', ['ORIEL_AXE_MODE' => $mode]);

    removeModeDirectory($directory);

    expect($verify->exitCode())->toBe(0, $verify->errorOutput())
        ->and($verify->output())->toContain('all still matching');
})->with(['light', 'dark']);

it('refuses a run whose lines carry more than one mode, beside a single-mode run that passes', function (): void {
    $directory = modeDirectory();
    $lines = wholeRunLines();
    writeModeLedger("{$directory}/axe-gate-r1-1_a.jsonl", $lines, 'light');
    $pure = modeScript($directory, 'bin/verify-axe-exceptions.php');

    file_put_contents("{$directory}/axe-gate-r1-1_a.jsonl", json_encode(['url' => 'x', 'incomplete' => [], 'mode' => 'dark'])."\n", FILE_APPEND);
    $mixed = modeScript($directory, 'bin/verify-axe-exceptions.php');

    removeModeDirectory($directory);

    expect($pure->exitCode())->toBe(0, $pure->errorOutput())
        ->and($mixed->exitCode())->toBe(1)
        ->and($mixed->errorOutput())->toContain('more than one mode')->toContain('light')->toContain('dark');
});

it('refuses a ledger written before the mode field, rather than guess which mode it measured', function (): void {
    $directory = modeDirectory();
    file_put_contents("{$directory}/axe-gate-r1-1_a.jsonl", implode('', array_map(static fn (array $line): string => json_encode($line)."\n", wholeRunLines())));

    $verify = modeScript($directory, 'bin/verify-axe-exceptions.php');
    $build = modeScript($directory, 'bin/build-axe-ledger.php');

    removeModeDirectory($directory);

    expect($verify->exitCode())->toBe(1)
        ->and($verify->errorOutput())->toContain('no mode')
        ->and($build->exitCode())->toBe(1)
        ->and($build->errorOutput())->toContain('no mode');
});

it('builds only from exactly one light run beside one dark run', function (array $runs, string $refusal): void {
    $directory = modeDirectory();

    foreach ($runs as $name => $mode) {
        writeModeLedger("{$directory}/{$name}", [['url' => 'x', 'incomplete' => []]], $mode);
    }

    $build = modeScript($directory, 'bin/build-axe-ledger.php');

    removeModeDirectory($directory);

    expect($build->exitCode())->toBe(1)
        ->and($build->errorOutput())->toContain($refusal);
})->with([
    'a light run alone' => [['axe-gate-r1-1_a.jsonl' => 'light'], 'no dark run'],
    'a dark run alone' => [['axe-gate-r1-1_a.jsonl' => 'dark'], 'no light run'],
    'two light runs beside a dark one' => [['axe-gate-r1-1_a.jsonl' => 'light', 'axe-gate-r2-1_a.jsonl' => 'light', 'axe-gate-r3-1_a.jsonl' => 'dark'], 'more than one run of the light mode'],
    'a serial dark run beside a parallel dark one' => [['axe-gate.jsonl' => 'dark', 'axe-gate-r2-1_a.jsonl' => 'dark', 'axe-gate-r3-1_a.jsonl' => 'light'], 'more than one run of the dark mode'],
]);

it('refuses a build whose run mixes modes', function (): void {
    $directory = modeDirectory();
    writeModeLedger("{$directory}/axe-gate-r1-1_a.jsonl", [['url' => 'x', 'incomplete' => []]], 'light');
    writeModeLedger("{$directory}/axe-gate-r1-2_b.jsonl", [['url' => 'x', 'incomplete' => []]], 'dark');
    writeModeLedger("{$directory}/axe-gate-r2-1_a.jsonl", [['url' => 'x', 'incomplete' => []]], 'dark');

    $build = modeScript($directory, 'bin/build-axe-ledger.php');

    removeModeDirectory($directory);

    expect($build->exitCode())->toBe(1)
        ->and($build->errorOutput())->toContain('more than one mode');
});

it('passes the pairing with one light and one dark run and judges narrowing on their summed count, the positive control', function (): void {
    $directory = modeDirectory();
    writeModeLedger("{$directory}/axe-gate-r1-1_a.jsonl", array_fill(0, 7, ['url' => 'x', 'incomplete' => []]), 'light');
    writeModeLedger("{$directory}/axe-gate-r1-2_b.jsonl", array_fill(0, 3, ['url' => 'x', 'incomplete' => []]), 'light');
    writeModeLedger("{$directory}/axe-gate-r2-1_a.jsonl", array_fill(0, 5, ['url' => 'x', 'incomplete' => []]), 'dark');

    $build = modeScript($directory, 'bin/build-axe-ledger.php');

    removeModeDirectory($directory);

    // Fifteen scans cannot replace the committed two-mode count, so the build stops at the
    // narrowing guard: past the pairing, and without writing the committed file.
    expect($build->exitCode())->toBe(1)
        ->and($build->errorOutput())->toContain('these runs cover 15 (10 light, 5 dark)')
        ->not->toContain('run of the');
});

it('writes a narrower ledger only when --accept-narrowing is passed, and says so', function (): void {
    $directory = modeDirectory();
    writeModeLedger("{$directory}/axe-gate-r1-1_a.jsonl", array_fill(0, 7, ['url' => 'x', 'incomplete' => []]), 'light');
    writeModeLedger("{$directory}/axe-gate-r2-1_a.jsonl", array_fill(0, 5, ['url' => 'x', 'incomplete' => []]), 'dark');
    $ledger = "{$directory}/ledger.md";
    $committed = "# The axe `incomplete` ledger\n\n## The findings\n\nMeasured over 20 axe scans.\n";
    file_put_contents($ledger, $committed);

    $refused = modeScript($directory, 'bin/build-axe-ledger.php', ['ORIEL_AXE_LEDGER' => $ledger]);
    $untouched = file_get_contents($ledger);
    $unknown = modeScript($directory, 'bin/build-axe-ledger.php', ['ORIEL_AXE_LEDGER' => $ledger], '--accept');
    $accepted = modeScript($directory, 'bin/build-axe-ledger.php', ['ORIEL_AXE_LEDGER' => $ledger], '--accept-narrowing');
    $written = AxeIncompleteGate::recordedScans($ledger);

    removeModeDirectory($directory);

    expect($refused->exitCode())->toBe(1)
        ->and($refused->errorOutput())->toContain('Refusing to narrow')->toContain('--accept-narrowing')
        ->and($untouched)->toBe($committed)
        ->and($unknown->exitCode())->toBe(1)
        ->and($accepted->exitCode())->toBe(0, $accepted->errorOutput())
        ->and($accepted->errorOutput())->toContain('ACCEPTING A NARROWER LEDGER: 20 scans replaced by 12 (7 light, 5 dark)')
        ->and($written)->toBe(12);
});

it('does not let --accept-narrowing excuse any other refusal', function (array $runs, string $refusal): void {
    $directory = modeDirectory();

    foreach ($runs as $name => $mode) {
        $line = ['url' => 'x', 'incomplete' => []];
        $mode === null
            ? file_put_contents("{$directory}/axe-gate-{$name}-1_a.jsonl", json_encode($line)."\n")
            : writeModeLedger("{$directory}/axe-gate-{$name}-1_a.jsonl", [$line], $mode);
    }

    $ledger = "{$directory}/ledger.md";

    $build = modeScript($directory, 'bin/build-axe-ledger.php', ['ORIEL_AXE_LEDGER' => $ledger], '--accept-narrowing');
    $written = is_file($ledger);

    removeModeDirectory($directory);

    expect($build->exitCode())->toBe(1)
        ->and($build->errorOutput())->toContain($refusal)
        ->and($written)->toBeFalse();
})->with([
    'a single mode run' => [['r1' => 'light'], 'no dark run'],
    'two runs of one mode' => [['r1' => 'light', 'r2' => 'light', 'r3' => 'dark'], 'more than one run of the light mode'],
    'an unmoded ledger' => [['r1' => 'light', 'r2' => 'dark', 'r3' => null], 'carry no mode'],
]);
