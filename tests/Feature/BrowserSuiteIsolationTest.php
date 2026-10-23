<?php

declare(strict_types=1);

/*
 * The browser suite runs under Pest's --parallel, where a worker loads only the test files it
 * runs. A function or constant one browser file declares and another uses is then undefined in
 * whichever worker runs the second file alone; serially it passed only because the declaring file
 * happened to load first. Shared helpers live in tests/Pest.php, which every process loads.
 */

/**
 * Each browser file's uses of a function or constant declared in a different browser file.
 *
 * @return list<string>
 */
function crossFileHelpers(string $directory): array
{
    $files = glob($directory.'/*.php') ?: [];
    $declared = [];
    $tokens = [];

    foreach ($files as $file) {
        $tokens[$file] = array_values(array_filter(
            PhpToken::tokenize((string) file_get_contents($file)),
            static fn (PhpToken $token): bool => ! $token->isIgnorable(),
        ));

        foreach ($tokens[$file] as $i => $token) {
            if ($token->is([T_FUNCTION, T_CONST]) && ($tokens[$file][$i + 1] ?? null)?->is(T_STRING)) {
                $declared[$tokens[$file][$i + 1]->text] ??= $file;
            }
        }
    }

    $uses = [];

    foreach ($tokens as $file => $list) {
        foreach ($list as $i => $token) {
            $owner = $declared[$token->text] ?? null;
            $previous = $list[$i - 1] ?? null;

            if (! $token->is(T_STRING) || $owner === null || $owner === $file
                || $previous?->is([T_FUNCTION, T_CONST, T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_NEW])) {
                continue;
            }

            $uses[] = basename($file).' uses '.$token->text.' from '.basename($owner);
        }
    }

    return array_values(array_unique($uses));
}

it('finds a helper one browser file declares and another uses', function (): void {
    $directory = sys_get_temp_dir().'/browser-isolation-'.getmypid();
    @mkdir($directory);
    file_put_contents("{$directory}/ATest.php", "<?php\nconst PROBE = 1;\nfunction seed(): void {}\nseed();\n");
    file_put_contents("{$directory}/BTest.php", "<?php\n// seed() is mentioned here only.\nseed();\n\$x = PROBE;\n\$page->seed();\n");
    file_put_contents("{$directory}/CTest.php", "<?php\n\$fn = function () {};\n");

    expect(crossFileHelpers($directory))->toBe(['BTest.php uses seed from ATest.php', 'BTest.php uses PROBE from ATest.php']);

    array_map('unlink', glob("{$directory}/*.php") ?: []);
    rmdir($directory);
});

it('keeps every browser file self-contained, so a worker that runs it alone has what it calls', function (): void {
    expect(crossFileHelpers(__DIR__.'/../Browser'))->toBe([]);
});
