<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Sink for the browser suite's axe results.
 *
 * The Pest browser plugin injects axe-core into every page and its
 * `assertNoAccessibilityIssues()` reads only `result.violations`, so every
 * finding axe classifies as needs-review (`result.incomplete`) is invisible to
 * the suite at every severity. The page-side recorder wraps `window.axe.run`
 * and posts each run here; the suite reads the file back and applies the gate.
 *
 * The plugin's HTTP server shares the test process, so this also records the
 * process id, which is what proves whether that sharing holds.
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
     * Start a fresh ledger. Called once per suite process, so a run's ledger is
     * its own and `bin/verify-axe-exceptions.php` reads exactly what this run
     * produced rather than an accumulation of every run since the last clean.
     */
    public static function reset(): void
    {
        self::$cursor = 0;

        if (is_file($path = self::path())) {
            unlink($path);
        }
    }

    /**
     * Container-free on purpose: the suite resets the ledger from `tests/Pest.php`
     * at bootstrap, before the application is booted, so `storage_path()` is not
     * available yet.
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
