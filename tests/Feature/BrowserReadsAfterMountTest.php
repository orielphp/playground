<?php

declare(strict_types=1);

/*
 * visit() returns on the load event and the Inertia app mounts after it (10 to 40ms on every
 * page), so a script() read straight after a visit reads whatever was drawn by then. The
 * assertions retry until they hold and a click waits for its element, but script() reads once.
 * This fails on a script() or content() read reached from a visit() with nothing in between
 * that waits: awaitMounted(), withoutMotion() (which calls it), an assertion, an interaction,
 * or a poll.
 *
 * The same holds for a resize after the mount: the viewport's media query changes, and the
 * table that derives its layout from them, land in a rendering step after resize() returns, so
 * a resize of a mounted page goes through resizeAndSettle(). One inside visit()'s chain, before
 * the mount, is drawn at that width from the start.
 */

const MOUNT_WAITS = '/^(assert(?!NoJavaScriptErrors|NoConsoleLogs|NoConsoleErrors|NoSmoke)\w*|click|fill|type|typeSlowly|press|keys|hover|select|check|uncheck|append|clear|drag|text|attribute|value|eventually|awaitDialogOpen|awaitDialogClosed|assertOpenOverlayAccessible|waitFor\w*|rightClick|doubleClick|radio|attach|submit)$/';

/**
 * Calls that wait once their argument has been evaluated, so they take effect at their closing
 * parenthesis.
 */
const MOUNT_WRAPPING_WAITS = ['withoutMotion', 'awaitMounted', 'sldReady', 'eventually', 'awaitDialogOpen', 'awaitDialogClosed'];

/**
 * @param  list<PhpToken>  $tokens
 */
function closingParenthesis(array $tokens, int $open): int
{
    $depth = 0;

    for ($k = $open; $k < count($tokens); $k++) {
        $depth += match ($tokens[$k]->text) {
            '(' => 1,
            ')' => -1,
            default => 0,
        };

        if ($depth === 0) {
            return $k;
        }
    }

    return count($tokens);
}

/**
 * Walks calls in order: a visit arms, a wait disarms, a read while armed is reported.
 *
 * @param  list<PhpToken>  $tokens
 * @param  array<string, true>  $visiting  file helpers that return an unwaited visit
 * @return array{armed: bool, reads: list<int>}
 */
function walkReads(array $tokens, int $from, int $to, array $visiting): array
{
    $armed = false;
    $reads = [];
    $disarmAt = [];

    for ($i = $from; $i < $to; $i++) {
        if (isset($disarmAt[$i])) {
            $armed = false;
        }

        $token = $tokens[$i];

        if (! $token->is(T_STRING) || ($tokens[$i + 1]->text ?? '') !== '(') {
            continue;
        }

        $isMethod = ($tokens[$i - 1] ?? null)?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR]) === true;

        match (true) {
            ! $isMethod && in_array($token->text, MOUNT_WRAPPING_WAITS, true) => $disarmAt[closingParenthesis($tokens, $i + 1)] = true,
            ! $isMethod && in_array($token->text, ['it', 'test'], true) => $armed = false,
            ! $isMethod && ($token->text === 'visit' || isset($visiting[$token->text])) => $armed = true,
            preg_match(MOUNT_WAITS, $token->text) === 1 => $armed = false,
            $armed && $isMethod && in_array($token->text, ['script', 'content'], true) => $reads[] = $token->line,
            default => null,
        };
    }

    return ['armed' => $armed, 'reads' => $reads];
}

/**
 * @return list<string>
 */
function readsBeforeMount(string $directory): array
{
    $found = [];

    foreach (glob($directory.'/*.php') ?: [] as $file) {
        $tokens = array_values(array_filter(
            PhpToken::tokenize((string) file_get_contents($file)),
            static fn (PhpToken $token): bool => ! $token->isIgnorable(),
        ));

        // Helpers that hand back a page still racing its mount count as a visit where they are
        // called.
        $visiting = [];

        foreach ([1, 2] as $pass) {
            foreach ($tokens as $i => $token) {
                if (! $token->is(T_FUNCTION) || ! ($tokens[$i + 1] ?? null)?->is(T_STRING)) {
                    continue;
                }

                $open = $i;

                while (isset($tokens[$open]) && $tokens[$open]->text !== '{') {
                    $open++;
                }

                $depth = 0;

                for ($close = $open; $close < count($tokens); $close++) {
                    $depth += match ($tokens[$close]->text) {
                        '{' => 1,
                        '}' => -1,
                        default => 0,
                    };

                    if ($depth === 0) {
                        break;
                    }
                }

                if (walkReads($tokens, $open, $close, $visiting)['armed']) {
                    $visiting[$tokens[$i + 1]->text] = true;
                }
            }
        }

        foreach (walkReads($tokens, 0, count($tokens), $visiting)['reads'] as $line) {
            $found[] = basename($file).':'.$line;
        }
    }

    return $found;
}

/**
 * @return list<string>
 */
function resizesAfterMount(string $directory): array
{
    $found = [];

    foreach (glob($directory.'/*.php') ?: [] as $file) {
        $tokens = array_values(array_filter(
            PhpToken::tokenize((string) file_get_contents($file)),
            static fn (PhpToken $token): bool => ! $token->isIgnorable(),
        ));
        $insideWait = [];

        foreach ($tokens as $i => $token) {
            if ($token->is(T_STRING) && in_array($token->text, ['withoutMotion', 'awaitMounted'], true) && ($tokens[$i + 1]->text ?? '') === '(') {
                $insideWait[] = closingParenthesis($tokens, $i + 1);
            }

            $insideWait = array_values(array_filter($insideWait, static fn (int $close): bool => $close > $i));

            if ($token->is(T_STRING) && $token->text === 'resize' && ($tokens[$i - 1] ?? null)?->is(T_OBJECT_OPERATOR) && $insideWait === []) {
                $found[] = basename($file).':'.$token->line;
            }
        }
    }

    return $found;
}

it('finds a resize of a mounted page that does not settle', function (): void {
    $directory = sys_get_temp_dir().'/browser-resize-'.getmypid();
    @mkdir($directory);
    file_put_contents("{$directory}/ATest.php", <<<'PHP'
        <?php
        it('resizes', function () {
            $page = withoutMotion(visit('/a')->inLightMode()->resize(390, 844));
            resizeAndSettle($page, 1280);
            $page->resize(390, 844);
            withoutMotion(visit('/a'))->resize(1280, 900);
        });
        PHP);

    expect(resizesAfterMount($directory))->toBe(['ATest.php:5', 'ATest.php:6']);

    unlink("{$directory}/ATest.php");
    rmdir($directory);
});

it('settles every resize of a mounted page in the browser suite', function (): void {
    expect(resizesAfterMount(__DIR__.'/../Browser'))->toBe([]);
});

it('finds a read taken before the page it visited has mounted', function (): void {
    $directory = sys_get_temp_dir().'/browser-mount-'.getmypid();
    @mkdir($directory);
    file_put_contents("{$directory}/ATest.php", <<<'PHP'
        <?php
        function openIt() { return visit('/a'); }
        function openSettled() { return withoutMotion(visit('/a')); }
        it('reads at once', function () {
            $page = visit('/a')->inLightMode();
            $page->script('document.title');
        });
        it('reads through a helper', function () {
            openIt()->script('document.title');
        });
        it('waits first', function () {
            $page = withoutMotion(visit('/a'));
            $page->script('document.title');
            awaitMounted(visit('/b'))->script('document.title');
            visit('/c')->assertSee('C')->script('document.title');
            openSettled()->script('document.title');
        });
        PHP);

    expect(readsBeforeMount($directory))->toBe(['ATest.php:6', 'ATest.php:9']);

    unlink("{$directory}/ATest.php");
    rmdir($directory);
});

it('waits for the mount before every read in the browser suite', function (): void {
    expect(readsBeforeMount(__DIR__.'/../Browser'))->toBe([]);
});
