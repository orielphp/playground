<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

/**
 * Sink for the browser suite's axe results. The Pest browser plugin's
 * `assertNoAccessibilityIssues()` reads only `result.violations`, so needs-review findings
 * (`result.incomplete`) are invisible to it. The page-side recorder wraps `window.axe.run` and
 * posts each run here; the suite reads the file back and applies the gate. It also records the
 * process id, which shows whether the plugin's HTTP server shares the test process.
 *
 * One ledger per process. A serial run writes `axe-gate.jsonl`; under Pest's --parallel each
 * worker writes `axe-gate-{run}-{worker}.jsonl`, because a worker is its own process with its own
 * first browser test, and one shared file would be deleted once per worker. The whole-run scripts
 * read the union through `ledgers()`.
 */
final class AxeGateRecorder
{
    /**
     * How many ledger lines the suite has already judged. The plugin's HTTP
     * server shares this process (measured: the recorder and the test report the
     * same pid), so a static is enough to give each test its own window.
     */
    private static int $cursor = 0;

    public static function cursor(): int
    {
        return self::$cursor;
    }

    public static function advance(int $lines): void
    {
        self::$cursor = $lines;
    }

    /**
     * The ledger this process last started, so a start is once per ledger rather than once per
     * process: a test that starts one in a temporary directory must not make the browser tests
     * after it skip the real one.
     */
    private static ?string $started = null;

    /**
     * Start a fresh ledger on the first browser test of a process, so a run's ledger is its own
     * and `bin/verify-axe-exceptions.php` reads exactly what this run produced. Not at bootstrap:
     * every Pest process boots `tests/Pest.php`, so a Feature run started beside the browser suite
     * used to delete the ledger mid-run and every record before it was lost.
     *
     * A worker clears every ledger but its own run's, so workers of one run never erase each
     * other, and a serial run clears them all.
     */
    public static function startRun(): void
    {
        $path = self::path();

        if (self::$started === $path) {
            return;
        }

        $run = self::run();
        self::$started = $path;
        self::$cursor = 0;

        // Silenced: every worker of a run clears the same stale ledgers at once, and a file another
        // worker removed first is the outcome wanted, not an error.
        // The other mode's run is kept, so a light run and the dark run after it can be built into
        // one ledger; a ledger with no mode predates the field and is stale whatever it measured.
        foreach (self::ledgers() as $ledger) {
            $other = self::modeOf($ledger);

            if (($run === null || ! str_starts_with(basename($ledger), "axe-gate-{$run}-")) && ($other === null || $other === self::mode())) {
                @unlink($ledger);
            }
        }

        @unlink($path);
    }

    /**
     * Container-free on purpose: `bin/verify-axe-exceptions.php` reads it without booting the
     * application. `ORIEL_AXE_DIR` moves it, for the tests that run the recorder in a process.
     */
    public static function directory(): string
    {
        return self::env('ORIEL_AXE_DIR') ?? dirname(__DIR__, 2).'/storage/framework/testing';
    }

    /**
     * This process's ledger. A worker is named by Paratest's UNIQUE_TEST_TOKEN rather than its
     * TEST_TOKEN, because a slot whose worker is restarted keeps its TEST_TOKEN and the new
     * worker's first browser test would otherwise delete the old one's records.
     */
    public static function path(): string
    {
        $run = self::run();

        if ($run === null) {
            return self::directory().'/axe-gate.jsonl';
        }

        $worker = self::env('UNIQUE_TEST_TOKEN') ?? self::env('TEST_TOKEN')
            ?? throw new RuntimeException('A parallel worker has no TEST_TOKEN, so its axe ledger cannot be told from the others\'. Run without --no-test-tokens.');

        return self::directory().'/axe-gate-'.$run.'-'.preg_replace('/[^A-Za-z0-9_]/', '', $worker).'.jsonl';
    }

    /**
     * Every ledger in the directory, serial and parallel, of any run.
     *
     * @return list<string>
     */
    public static function ledgers(): array
    {
        return glob(self::directory().'/axe-gate*.jsonl') ?: [];
    }

    /**
     * The run a ledger belongs to: the serial file is its own run.
     */
    public static function runOf(string $ledger): string
    {
        return preg_match('/^axe-gate-([A-Za-z0-9]+)-/', basename($ledger), $m) === 1 ? $m[1] : 'serial';
    }

    /**
     * The parallel run this worker belongs to, named by `tests/Pest.php` in the parent and
     * inherited by every worker, or null serially. A worker without one cannot tell its own
     * run's ledgers from a stale one's, so it refuses rather than guess.
     */
    private static function run(): ?string
    {
        if (self::env('PARATEST') !== '1') {
            return null;
        }

        $run = self::env('ORIEL_AXE_RUN')
            ?? throw new RuntimeException('A parallel worker has no ORIEL_AXE_RUN, which tests/Pest.php sets in the parent process, so it cannot tell this run\'s axe ledgers from a stale one\'s.');

        return preg_replace('/[^A-Za-z0-9]/', '', $run);
    }

    /**
     * The theme this process scans in, as `tests/Pest.php` reads `ORIEL_AXE_MODE`: light unless dark
     * is asked for.
     */
    public static function mode(): string
    {
        return self::env('ORIEL_AXE_MODE') ?? 'light';
    }

    /**
     * The mode a ledger was written in, read off its first line, or null for a ledger written
     * before records carried one, which no script can attribute to either mode.
     */
    public static function modeOf(string $ledger): ?string
    {
        $handle = @fopen($ledger, 'r');
        $line = $handle === false ? false : fgets($handle);

        if ($handle !== false) {
            fclose($handle);
        }

        $decoded = is_string($line) ? json_decode($line, true) : null;

        return is_array($decoded) && is_string($decoded['mode'] ?? null) ? $decoded['mode'] : null;
    }

    /**
     * Every mode a set of ledgers' lines carry, records and markers alike, with `null` for a line
     * that carries none.
     *
     * @param  list<string>  $ledgers
     * @return list<string|null>
     */
    public static function modesIn(array $ledgers): array
    {
        $modes = [];

        foreach ($ledgers as $ledger) {
            foreach (file($ledger, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                $decoded = json_decode($line, true);
                $modes[] = is_array($decoded) && is_string($decoded['mode'] ?? null) ? $decoded['mode'] : null;
            }
        }

        return array_values(array_unique($modes));
    }

    private static function env(string $name): ?string
    {
        $value = $_SERVER[$name] ?? $_ENV[$name] ?? getenv($name);

        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function record(array $payload): void
    {
        $path = self::path();

        if (! is_dir($directory = dirname($path))) {
            mkdir($directory, 0777, true);
        }

        file_put_contents(
            $path,
            json_encode($payload + ['pid' => getmypid(), 'mode' => self::mode()], JSON_UNESCAPED_SLASHES)."\n",
            FILE_APPEND | LOCK_EX,
        );
    }

    /**
     * Closes a test's window in the ledger: its scans precede the marker, which names its class.
     */
    public static function marker(string $name, string $class): void
    {
        self::record(['marker' => 'test', 'name' => $name, 'class' => $class]);
    }
}
