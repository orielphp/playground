<?php

declare(strict_types=1);

use App\Support\AxeGateRecorder;
use Illuminate\Support\Facades\Process;
use Tests\Support\AxeIncompleteGate;

/*
 * The evidence guard on `bin/verify-axe-exceptions.php`.
 *
 * A dark-mode ledger once held 240 scans to the light run's 411: every record before the 31st
 * test file was gone, and the 200-scan floor let it through, so lost evidence read as fewer
 * findings. A count cannot tell a short suite from a ledger that lost its head. A per-file check
 * can: every browser test file that scans must have at least one scan attributed to it.
 */

function evidenceLedger(array $lines): string
{
    $path = tempnam(sys_get_temp_dir(), 'axe-gate-');
    file_put_contents($path, implode("\n", array_map(
        static fn (array $line): string => json_encode($line, JSON_UNESCAPED_SLASHES),
        $lines,
    ))."\n");

    return $path;
}

function scan(): array
{
    return ['url' => 'http://127.0.0.1/x', 'incomplete' => [], 'mode' => 'light'];
}

function marker(string $class): array
{
    return ['marker' => 'test', 'name' => 'a test', 'class' => $class, 'mode' => 'light'];
}

it('names every scanning file a ledger holds no scan for, which is how a lost head reads', function (): void {
    // A test's scans precede its marker. ATest's records went with the head, DTest never ran.
    $path = evidenceLedger([marker('ATest'), scan(), marker('BTest'), scan(), scan(), marker('CTest')]);

    expect(AxeIncompleteGate::unevidencedFiles([$path], ['ATest', 'BTest', 'CTest', 'DTest']))
        ->toBe(['ATest', 'DTest']);

    unlink($path);
});

it('finds nothing missing in a whole ledger', function (): void {
    $path = evidenceLedger([scan(), marker('ATest'), scan(), marker('BTest'), marker('BTest')]);

    expect(AxeIncompleteGate::unevidencedFiles([$path], ['ATest', 'BTest']))->toBe([]);

    unlink($path);
});

it('names every expected file when the ledger is not there', function (): void {
    expect(AxeIncompleteGate::unevidencedFiles(['/nonexistent/axe-gate.jsonl'], ['ATest']))
        ->toBe(['ATest']);
});

it('expects the browser files that call a scan, and only those', function (): void {
    $directory = sys_get_temp_dir().'/axe-evidence-'.getmypid();
    @mkdir($directory);
    file_put_contents("{$directory}/ScansTest.php", "<?php\n\$page->assertNoAccessibilityIssues();\n");
    file_put_contents("{$directory}/OverlayTest.php", "<?php\nassertOpenOverlayAccessible(\$page);\n");
    file_put_contents("{$directory}/QuietTest.php", "<?php\n\$page->assertSee('x');\n");

    expect(AxeIncompleteGate::scanningFiles($directory))->toBe(['OverlayTest', 'ScansTest']);

    array_map('unlink', glob("{$directory}/*.php") ?: []);
    rmdir($directory);
});

it('is live against the real browser suite rather than only against its fixtures', function (): void {
    expect(AxeIncompleteGate::scanningFiles(__DIR__.'/../Browser'))
        ->toContain('OrielActionsTest', 'OrielItemFlagsTest');
});

it('keeps the last run\'s ledger when another Pest process boots, and starts afresh on the first browser test', function (): void {
    // In a directory of its own: startRun() in this process would otherwise clear the real ledgers,
    // and a parallel run's worker ledgers are not this test's to restore.
    $directory = sys_get_temp_dir().'/axe-evidence-boot-'.getmypid();
    @mkdir($directory);
    $_SERVER['ORIEL_AXE_DIR'] = $directory;

    try {
        $path = AxeGateRecorder::path();
        file_put_contents($path, "{\"probe\":1}\n");
        file_put_contents("{$directory}/axe-gate-r0-1_a.jsonl", "{\"probe\":0}\n");

        // Any Pest process boots `tests/Pest.php`. It used to delete the ledger there, so a Feature run
        // started while the browser suite ran erased every record written before it. A --parallel
        // process boots it in the parent too, where it names the run and must delete nothing.
        $child = Process::path(base_path())->env(['ORIEL_AXE_DIR' => $directory])->run([PHP_BINARY, 'artisan', 'test', '--filter=permits a first write']);
        $parallel = Process::path(base_path())->env(['ORIEL_AXE_DIR' => $directory])->run([PHP_BINARY, 'artisan', 'test', '--parallel', '--processes=2', '--testsuite=Feature', '--filter=permits a first write']);

        expect($child->successful())->toBeTrue($child->output().$child->errorOutput())
            ->and($parallel->successful())->toBeTrue($parallel->output().$parallel->errorOutput())
            ->and(file_get_contents($path))->toBe("{\"probe\":1}\n")
            ->and(file_get_contents("{$directory}/axe-gate-r0-1_a.jsonl"))->toBe("{\"probe\":0}\n");

        AxeGateRecorder::startRun();

        expect(is_file($path))->toBeFalse();

        // Once per process: every later browser test appends to the same ledger.
        file_put_contents($path, "{\"probe\":2}\n");
        AxeGateRecorder::startRun();

        expect(file_get_contents($path))->toBe("{\"probe\":2}\n");
    } finally {
        unset($_SERVER['ORIEL_AXE_DIR']);
    }
    array_map('unlink', glob("{$directory}/*") ?: []);
    rmdir($directory);
});

it('fails the verifier loudly on a ledger that lost evidence, past the scan floor', function (): void {
    $directory = sys_get_temp_dir().'/axe-evidence-lost-'.getmypid();
    @mkdir($directory);
    $path = "{$directory}/axe-gate.jsonl";

    // 250 scans, well past the 200 floor, every one from a single file.
    file_put_contents($path, str_repeat(json_encode(scan())."\n", 250).json_encode(marker('OrielWizardTest'))."\n");
    $lost = Process::path(base_path())->env(['ORIEL_AXE_DIR' => $directory])->run([PHP_BINARY, 'bin/verify-axe-exceptions.php']);

    // The positive control: one scan per scanning file clears this check and reaches the next.
    $whole = '';
    foreach (AxeIncompleteGate::scanningFiles(base_path('tests/Browser')) as $file) {
        $whole .= str_repeat(json_encode(scan())."\n", 5).json_encode(marker($file))."\n";
    }
    file_put_contents($path, $whole);
    $evidenced = Process::path(base_path())->env(['ORIEL_AXE_DIR' => $directory])->run([PHP_BINARY, 'bin/verify-axe-exceptions.php']);

    unlink($path);
    rmdir($directory);

    expect($lost->exitCode())->toBe(1)
        ->and($lost->errorOutput())->toContain('holds 250 scans but NONE from these browser test files')
        ->toContain('OrielActionsTest')
        ->not->toContain('OrielWizardTest')
        ->and($evidenced->errorOutput())->not->toContain('NONE from these browser test files')
        ->toContain('matched NOTHING');
});
