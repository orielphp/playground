<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Sink for the browser suite's axe results. The Pest browser plugin's
 * `assertNoAccessibilityIssues()` reads only `result.violations`, so needs-review findings
 * (`result.incomplete`) are invisible to it. The page-side recorder wraps `window.axe.run` and
 * posts each run here; the suite reads the file back and applies the gate. It also records the
 * process id, which shows whether the plugin's HTTP server shares the test process.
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

    private static bool $started = false;

    /**
     * Start a fresh ledger on the first browser test of a process, so a run's ledger is its own
     * and `bin/verify-axe-exceptions.php` reads exactly what this run produced. Not at bootstrap:
     * every Pest process boots `tests/Pest.php`, so a Feature run started beside the browser suite
     * used to delete the ledger mid-run and every record before it was lost.
     */
    public static function startRun(): void
    {
        if (self::$started) {
            return;
        }

        self::$started = true;
        self::$cursor = 0;

        if (is_file($path = self::path())) {
            unlink($path);
        }
    }

    /**
     * Container-free on purpose: `bin/verify-axe-exceptions.php` reads it without booting the
     * application.
     */
    public static function path(): string
    {
        return dirname(__DIR__, 2).'/storage/framework/testing/axe-gate.jsonl';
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
            json_encode($payload + ['pid' => getmypid()], JSON_UNESCAPED_SLASHES)."\n",
            FILE_APPEND | LOCK_EX,
        );
    }
}
