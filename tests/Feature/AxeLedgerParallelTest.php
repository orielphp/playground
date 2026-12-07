<?php

declare(strict_types=1);

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\Process;
use Tests\Support\AxeIncompleteGate;

/*
 * The axe ledger under Pest's --parallel. Serially the ledger is one file that the first browser
 * test of a run deletes. Every worker is its own process with its own first browser test, so a
 * single file would be deleted once per worker, each erasing the records the others had written.
 * The ledger is one file per worker, named for the run and the worker, and the whole-run scripts
 * read the union. Real processes, because the token and the run are environment a worker
 * inherits, not state one process can fake for another.
 */

function axeDirectory(): string
{
    $directory = sys_get_temp_dir().'/axe-parallel-'.getmypid().'-'.bin2hex(random_bytes(3));
    mkdir($directory);

    return $directory;
}

function removeAxeDirectory(string $directory): void
{
    array_map('unlink', glob("{$directory}/*") ?: []);
    rmdir($directory);
}

/**
 * Runs the recorder in its own process, as a worker (a token and a run) or serially (neither).
 *
 * @param  array<string, string>  $env
 */
function recorderProcess(string $directory, array $env, string $code): ProcessResult
{
    $script = 'require "vendor/autoload.php"; use App\Support\AxeGateRecorder; '.$code;

    return Process::path(base_path())
        ->env(['ORIEL_AXE_DIR' => $directory, 'PARATEST' => false, 'TEST_TOKEN' => false, 'UNIQUE_TEST_TOKEN' => false, 'ORIEL_AXE_RUN' => false, ...$env])
        ->run([PHP_BINARY, '-r', $script]);
}

function worker(string $run, int $token, string $unique): array
{
    return ['PARATEST' => '1', 'TEST_TOKEN' => (string) $token, 'UNIQUE_TEST_TOKEN' => "{$token}_{$unique}", 'ORIEL_AXE_RUN' => $run];
}

/** @return list<string> */
function ledgerLines(string $directory): array
{
    $lines = [];

    foreach (glob("{$directory}/axe-gate*.jsonl") ?: [] as $file) {
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $lines[] = basename($file).' '.json_decode($line, true)['n'];
        }
    }

    sort($lines);

    return $lines;
}

it('keeps every worker\'s records when two workers of one run each start their ledger', function (): void {
    $directory = axeDirectory();

    $first = recorderProcess($directory, worker('r1', 1, 'a'), 'AxeGateRecorder::startRun(); AxeGateRecorder::record(["n" => 1]);');
    $second = recorderProcess($directory, worker('r1', 2, 'b'), 'AxeGateRecorder::startRun(); AxeGateRecorder::record(["n" => 2]);');

    expect($first->successful())->toBeTrue($first->errorOutput())
        ->and($second->successful())->toBeTrue($second->errorOutput())
        ->and(ledgerLines($directory))->toBe(['axe-gate-r1-1_a.jsonl 1', 'axe-gate-r1-2_b.jsonl 2']);

    removeAxeDirectory($directory);
});

it('keeps a restarted worker slot\'s earlier records, because the slot number repeats and the worker does not', function (): void {
    $directory = axeDirectory();

    recorderProcess($directory, worker('r1', 1, 'a'), 'AxeGateRecorder::startRun(); AxeGateRecorder::record(["n" => 1]);');
    recorderProcess($directory, worker('r1', 1, 'c'), 'AxeGateRecorder::startRun(); AxeGateRecorder::record(["n" => 3]);');

    expect(ledgerLines($directory))->toBe(['axe-gate-r1-1_a.jsonl 1', 'axe-gate-r1-1_c.jsonl 3']);

    removeAxeDirectory($directory);
});

it('clears an earlier run\'s ledgers, serial and parallel, on a worker\'s first browser test', function (): void {
    $directory = axeDirectory();
    file_put_contents("{$directory}/axe-gate.jsonl", "{\"n\":0}\n");
    file_put_contents("{$directory}/axe-gate-r0-1_z.jsonl", "{\"n\":0}\n");
    file_put_contents("{$directory}/axe-gate-r0-3_y.jsonl", "{\"n\":0}\n");

    recorderProcess($directory, worker('r1', 1, 'a'), 'AxeGateRecorder::startRun(); AxeGateRecorder::record(["n" => 1]);');

    expect(ledgerLines($directory))->toBe(['axe-gate-r1-1_a.jsonl 1']);

    removeAxeDirectory($directory);
});

it('clears every earlier ledger on a serial run\'s first browser test, and keeps the plain name', function (): void {
    $directory = axeDirectory();
    file_put_contents("{$directory}/axe-gate-r0-1_z.jsonl", "{\"n\":0}\n");
    file_put_contents("{$directory}/axe-gate.jsonl", "{\"n\":0}\n");

    $serial = recorderProcess($directory, [], 'AxeGateRecorder::startRun(); AxeGateRecorder::record(["n" => 1]); AxeGateRecorder::startRun(); AxeGateRecorder::record(["n" => 2]);');

    expect($serial->successful())->toBeTrue($serial->errorOutput())
        ->and(ledgerLines($directory))->toBe(['axe-gate.jsonl 1', 'axe-gate.jsonl 2']);

    removeAxeDirectory($directory);
});

it('refuses to record as a worker it cannot name, rather than share one file and erase the others', function (array $env, string $missing): void {
    $directory = axeDirectory();

    $result = recorderProcess($directory, $env, 'AxeGateRecorder::startRun();');

    expect($result->successful())->toBeFalse()
        ->and($result->errorOutput().$result->output())->toContain($missing)
        ->and(glob("{$directory}/*") ?: [])->toBe([]);

    removeAxeDirectory($directory);
})->with([
    'no token (--no-test-tokens)' => [['PARATEST' => '1', 'ORIEL_AXE_RUN' => 'r1'], 'TEST_TOKEN'],
    'no run (tests/Pest.php did not name one)' => [['PARATEST' => '1', 'TEST_TOKEN' => '1', 'UNIQUE_TEST_TOKEN' => '1_a'], 'ORIEL_AXE_RUN'],
]);

/**
 * A scan for every documented exception except those named, each shaped the way its matcher
 * requires, so a ledger can be built in which one exception matches only in a chosen file.
 *
 * @param  list<string>  $only
 * @return list<array<string, mixed>>
 */
function exceptionScans(array $only): array
{
    $html = [
        'reka-names-a-tag-chip-with-its-own-text' => '<span data-reka-collection-item>',
        'axe-cannot-judge-one-letter-initials-under-a-toast' => '<span data-slot="shell-user-initials">A</span>',
        'axe-reads-a-stacked-label-as-text-around-a-row-link' => '<a href="/x/edit" data-slot="table-row-link">Jo Rau</a>',
    ];

    $scans = [];

    foreach (AxeIncompleteGate::exceptions() as $exception) {
        if (! in_array($exception['id'], $only, true)) {
            continue;
        }

        $scans[] = [
            'url' => 'http://127.0.0.1/x',
            'modalOpen' => $exception['modalOpen'] ?? false,
            'incomplete' => [[
                'id' => $exception['rule'],
                'impact' => 'serious',
                'nodes' => [['html' => $html[$exception['id']] ?? '<div>', 'place' => $exception['place'] ?? null, 'checks' => [['messageKey' => $exception['messageKey'] === '-' ? null : $exception['messageKey']]]]],
            ]],
        ];
    }

    return $scans;
}

/**
 * Every line carries the mode the recorder stamps, light unless named.
 *
 * @param  list<array<string, mixed>>  $lines
 */
function writeLedger(string $path, array $lines, string $mode = 'light'): void
{
    file_put_contents($path, implode('', array_map(static fn (array $line): string => json_encode($line + ['mode' => $mode], JSON_UNESCAPED_SLASHES)."\n", $lines)));
}

/**
 * Every scanning browser file evidenced, with the floor cleared, as one worker's ledger.
 *
 * @param  list<array<string, mixed>>  $extra
 * @return list<array<string, mixed>>
 */
function evidencedLedger(array $extra): array
{
    $lines = [];

    foreach (AxeIncompleteGate::scanningFiles(base_path('tests/Browser')) as $file) {
        $lines = [...$lines, ...array_fill(0, 5, ['url' => 'http://127.0.0.1/x', 'incomplete' => []]), ['marker' => 'test', 'name' => 'a test', 'class' => $file]];
    }

    return [...$lines, ...$extra, ['marker' => 'test', 'name' => 'a test', 'class' => 'OrielActionsTest']];
}

it('judges exception vacuity over every worker\'s ledger, so an exception matching only in the second is alive', function (): void {
    $directory = axeDirectory();
    $ids = array_column(AxeIncompleteGate::exceptions(), 'id');
    $last = array_pop($ids);

    writeLedger("{$directory}/axe-gate-r1-1_a.jsonl", evidencedLedger(exceptionScans($ids)));
    $alone = Process::path(base_path())->env(['ORIEL_AXE_DIR' => $directory])->run([PHP_BINARY, 'bin/verify-axe-exceptions.php']);

    writeLedger("{$directory}/axe-gate-r1-2_b.jsonl", [...exceptionScans([$last]), ['marker' => 'test', 'name' => 'a test', 'class' => 'OrielTagsTest']]);
    $merged = Process::path(base_path())->env(['ORIEL_AXE_DIR' => $directory])->run([PHP_BINARY, 'bin/verify-axe-exceptions.php']);

    removeAxeDirectory($directory);

    // The control: the first worker's ledger alone leaves exactly that exception unmatched.
    expect($alone->exitCode())->toBe(1)
        ->and($alone->errorOutput())->toContain('matched NOTHING')->toContain($last)
        ->and($merged->exitCode())->toBe(0, $merged->errorOutput())
        ->and($merged->output())->toContain('all still matching');
});

it('judges evidence per worker ledger, so a scan a crashed worker left without its marker is not credited to another file', function (): void {
    $directory = axeDirectory();
    $files = AxeIncompleteGate::scanningFiles(base_path('tests/Browser'));
    $orphaned = array_pop($files);

    // Worker 1 crashed mid-test: its last scans have no marker. Worker 2's ledger opens with a
    // marker for the file that worker 1 was running. Read as one stream, the orphans would evidence
    // it.
    writeLedger("{$directory}/axe-gate-r1-1_a.jsonl", [['url' => 'x', 'incomplete' => []]]);
    writeLedger("{$directory}/axe-gate-r1-2_b.jsonl", [['marker' => 'test', 'name' => 'a test', 'class' => $orphaned]]);

    expect(AxeIncompleteGate::unevidencedFiles(glob("{$directory}/axe-gate*.jsonl") ?: [], [$orphaned]))->toBe([$orphaned]);

    removeAxeDirectory($directory);
});

it('refuses a directory holding more than one run\'s ledgers rather than merge them', function (array $names): void {
    $directory = axeDirectory();

    foreach ($names as $name) {
        writeLedger("{$directory}/{$name}", evidencedLedger(exceptionScans(array_column(AxeIncompleteGate::exceptions(), 'id'))));
    }

    $verify = Process::path(base_path())->env(['ORIEL_AXE_DIR' => $directory])->run([PHP_BINARY, 'bin/verify-axe-exceptions.php']);
    $build = Process::path(base_path())->env(['ORIEL_AXE_DIR' => $directory])->run([PHP_BINARY, 'bin/build-axe-ledger.php']);

    removeAxeDirectory($directory);

    expect($verify->exitCode())->toBe(1)
        ->and($verify->errorOutput())->toContain('more than one run')
        ->and($build->exitCode())->toBe(1)
        ->and($build->errorOutput())->toContain('more than one run');
})->with([
    'serial beside parallel' => [['axe-gate.jsonl', 'axe-gate-r1-1_a.jsonl']],
    'two parallel runs' => [['axe-gate-r1-1_a.jsonl', 'axe-gate-r2-1_a.jsonl']],
]);

it('passes the verifier over one parallel run\'s ledgers, the positive control for the refusal', function (): void {
    $directory = axeDirectory();
    writeLedger("{$directory}/axe-gate-r1-1_a.jsonl", evidencedLedger(exceptionScans(array_column(AxeIncompleteGate::exceptions(), 'id'))));
    writeLedger("{$directory}/axe-gate-r1-2_b.jsonl", [['url' => 'x', 'incomplete' => []], ['marker' => 'test', 'name' => 'a test', 'class' => 'OrielTagsTest']]);

    $verify = Process::path(base_path())->env(['ORIEL_AXE_DIR' => $directory])->run([PHP_BINARY, 'bin/verify-axe-exceptions.php']);

    removeAxeDirectory($directory);

    expect($verify->exitCode())->toBe(0, $verify->errorOutput());
});

it('judges the builder\'s refuse-to-narrow check over the merged count of every worker\'s ledger', function (): void {
    $directory = axeDirectory();
    writeLedger("{$directory}/axe-gate-r1-1_a.jsonl", [...array_fill(0, 10, ['url' => 'x', 'incomplete' => []]), ['marker' => 'test', 'name' => 'a test', 'class' => 'ATest']]);
    writeLedger("{$directory}/axe-gate-r1-2_b.jsonl", [...array_fill(0, 5, ['url' => 'x', 'incomplete' => []]), ['marker' => 'test', 'name' => 'a test', 'class' => 'BTest']]);
    writeLedger("{$directory}/axe-gate-r2-1_a.jsonl", [...array_fill(0, 4, ['url' => 'x', 'incomplete' => []]), ['marker' => 'test', 'name' => 'a test', 'class' => 'ATest']], 'dark');

    $build = Process::path(base_path())->env(['ORIEL_AXE_DIR' => $directory])->run([PHP_BINARY, 'bin/build-axe-ledger.php']);

    removeAxeDirectory($directory);

    expect($build->exitCode())->toBe(1)
        ->and($build->errorOutput())->toContain('these runs cover 19 (15 light, 4 dark)');
});

it('lets every worker of a run clear the same stale ledgers at once without a warning', function (): void {
    // Every worker reaches its first browser test together, so they glob and unlink the same stale
    // files. Laravel turns the loser's "No such file" warning into an exception in a browser test.
    $directory = axeDirectory();

    foreach (range(1, 2000) as $i) {
        touch("{$directory}/axe-gate-r0-{$i}_z.jsonl");
    }

    $workers = array_map(
        static fn (int $token) => Process::path(base_path())
            ->env(['ORIEL_AXE_DIR' => $directory, ...worker('r1', $token, 'w')])
            ->start([PHP_BINARY, '-r', 'require "vendor/autoload.php"; App\Support\AxeGateRecorder::startRun();']),
        range(1, 6),
    );
    $errors = implode('', array_map(static fn ($process): string => $process->wait()->errorOutput().$process->wait()->output(), $workers));

    expect($errors)->not->toContain('No such file')
        ->and(glob("{$directory}/axe-gate-r0-*") ?: [])->toBe([]);

    removeAxeDirectory($directory);
});

it('starts afresh once per ledger rather than once per process, so a start against one directory does not skip the next', function (): void {
    $first = axeDirectory();
    $second = axeDirectory();
    file_put_contents("{$second}/axe-gate.jsonl", "{\"n\":0}\n");

    $result = recorderProcess($first, [], '$_SERVER["ORIEL_AXE_DIR"] = "'.$first.'"; AxeGateRecorder::startRun(); $_SERVER["ORIEL_AXE_DIR"] = "'.$second.'"; AxeGateRecorder::startRun(); AxeGateRecorder::record(["n" => 1]);');

    expect($result->successful())->toBeTrue($result->errorOutput())
        ->and(ledgerLines($second))->toBe(['axe-gate.jsonl 1']);

    removeAxeDirectory($first);
    removeAxeDirectory($second);
});
