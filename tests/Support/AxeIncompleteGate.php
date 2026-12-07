<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * The browser suite's needs-review gate.
 *
 * axe-core returns three result groups. `assertNoAccessibilityIssues()` evaluates `((await
 * window.axe.run()).violations)` and never touches `result.incomplete`, so every finding axe
 * classifies as needs-review would be invisible at every severity, including critical. The
 * page-side recorder in `resources/views/app.blade.php` wraps `window.axe.run` and posts the whole
 * result to a collector; this class is the verdict.
 *
 * The verdict lives here, in the suite, rather than in the page, because the page is the wrong
 * place to decide what fails a test. The page only reports.
 *
 * THE SEVERITY FLOOR mirrors the violation floor exactly: critical and serious fail, moderate and
 * minor do not. That is symmetry rather than leniency: moderate violations already pass this suite
 * (`page-has-heading-one` and `region` on `/oriel-projects`). Moderate and minor needs-review
 * findings are recorded in `docs/axe-incomplete-ledger.md` instead of gated.
 *
 * EXCEPTIONS ARE KEYED ON rule + messageKey + a node matcher, never on a rule id alone.
 * `aria-valid-attr-value` covers both the `controlsWithinPopup` reason, which axe cannot decide by
 * construction, and the `noId` reason, which is a live dangling idref. A rule-keyed exception
 * would suppress both, and `noId` is a real defect class.
 */
final class AxeIncompleteGate
{
    /**
     * Impacts that fail the suite, mirroring the plugin's own default $level of 1.
     */
    private const GATED = ['critical', 'serious'];

    /**
     * The documented exceptions.
     *
     * Every entry names the MECHANISM (why axe cannot decide), a FALSIFIER (what would make the
     * finding a true positive and this entry indefensible), and where the DOM offers one, an
     * EXPIRY that retires the entry by itself. An entry that matches nothing across a full run
     * fails, via `deadExceptions()`, which is what keeps "self-expiring" a property rather than an
     * aspiration.
     *
     * `node` is a regular expression over the node's outer HTML, or null for "any node reaching
     * this rule and reason". `modalOpen` requires that a dialog was actually in the DOM when the
     * scan ran. `place` requires each named fact the page recorder measured about the node (where
     * it sat in the shell's sidebar) to hold exactly; an unplaced node satisfies none.
     *
     * @return list<array{
     *     id: string, rule: string, messageKey: string, node: ?string,
     *     modalOpen?: bool, place?: array<string, bool>, why: string, falsifier: string, expiry: string
     * }>
     */
    public static function exceptions(): array
    {
        return [
            [
                'id' => 'axe-cannot-resolve-aria-controls-under-haspopup',
                'rule' => 'aria-valid-attr-value',
                'messageKey' => 'controlsWithinPopup',
                'node' => null,
                'why' => 'axe declines to have an opinion here, by construction. In axe-core 4.10.3 the '
                    ."`aria-valid-attr-value` evaluator's handler for `aria-controls` takes NO parameter: it ignores the "
                    .'id-existence result it is handed and sets `messageKey: "controlsWithinPopup"` unconditionally '
                    .'whenever `aria-haspopup` is present and not "false". So this is not a verdict about the page, it '
                    .'is axe reporting that it declined to reach one. Measured rather than inferred: with the global '
                    .'search popup OPEN, `aria-controls` resolves to a present element (`controlsIdExists: true`) and '
                    .'the critical still fires; and an unrelated reka popover trigger carrying an EMPTY `aria-controls` '
                    .'produces the identical finding, so it tracks the presence of `aria-haspopup` and nothing else.',
                'falsifier' => 'The sibling reason on this same rule stays gated. If a referenced id genuinely does not '
                    .'exist, axe reports `messageKey: "noId"`, which this entry does not cover and which fails the '
                    .'suite. That is asserted, not asserted-about: `OrielSavedViewsTest` carries a live `noId` '
                    .'regression test, and the mutation seam plants a dangling idref and confirms this gate reds.',
                'expiry' => "Retire when axe's `aria-controls` handler consumes the id-existence result instead of "
                    .'discarding it. Until then no DOM marker can retire this, because the defect is in the scanner.',
            ],
            [
                'id' => 'axe-cannot-evaluate-a-focus-trap',
                'rule' => 'aria-hidden-focus',
                'messageKey' => '-',
                'node' => null,
                'modalOpen' => true,
                'why' => 'axe emits the `focusable-modal-open` check ONLY while its `isModalOpen()` heuristic is true, '
                    .'and its message is a question rather than a finding: "Check that focusable elements are not '
                    .'tabbable in the current state". It cannot evaluate a focus trap, so it asks. Every scan that '
                    .'produced it in the inventory had a dialog, alert dialog or slide-over open, and the flagged '
                    .'nodes are the page chrome underneath. axe counts a lone `alertdialog` too: the same check id '
                    .'appears over a `role="dialog"` modal and over a lone confirmation.',
                'falsifier' => 'The recorded `modalOpen` (the page recorder counts `dialog`, `alertdialog`, `aria-modal` '
                    .'and open `<dialog>`) must be true, so this entry cannot cover a scan with no dialog '
                    .'in the DOM; such a finding fails. And the trap itself is asserted independently by '
                    ."`OrielActionsTest`'s \"opens a slide-over, traps focus in it, and closes it\" and, for a lone "
                    .'confirmation, by `OrielLoneConfirmationTest` (Tab and Shift+Tab walks, reclaimed programmatic '
                    .'focus, and a no-dialog positive control), which is the question axe declined to answer.',
                'expiry' => 'Retire when axe can evaluate focus containment, or when the check stops firing with a '
                    .'modal open. The `modalOpen` condition already narrows it to exactly the state axe describes.',
            ],
            [
                'id' => 'axe-cannot-resolve-an-overlapped-background',
                'rule' => 'color-contrast',
                'messageKey' => 'bgOverlap',
                'node' => null,
                'why' => 'These findings carry NO ratio. axe could not resolve a background colour because another '
                    .'element overlaps the node, so it produced no measurement to act on rather than a measurement '
                    .'that failed. Where axe CAN resolve the background and the ratio is short, it reports a '
                    .'`color-contrast` VIOLATION, which this suite has always gated and still does.',
                'falsifier' => 'Any `color-contrast` reason where axe DOES compute a ratio is outside this entry, '
                    .'`equalRatio` included. And the human half is not skipped: standing rule 3(b) reviews every '
                    .'UI-affecting change visually in light and dark, which is the judgment axe deferred.',
                'expiry' => 'Retire when axe resolves backgrounds through overlapping elements; the finding then '
                    .'becomes either a pass or a gated violation on its own.',
            ],
            [
                'id' => 'axe-cannot-resolve-an-obscured-background',
                'rule' => 'color-contrast',
                'messageKey' => 'elmPartiallyObscured',
                'node' => null,
                // Outside the shell's sidebar only, which is every node it covered before the shell
                // existed. Sidebar nodes answer to the entry below or fail.
                'place' => ['inSidebar' => false],
                'why' => 'The same class as `bgOverlap` and recorded separately so it must justify itself separately: '
                    .'axe reports that the node is partially obscured by another element, produces no ratio, and asks '
                    .'for review.',
                'falsifier' => 'As above: a computed ratio is never covered here, and the visual pass covers the '
                    .'judgment. A partially obscured node anywhere in the shell sidebar is outside this entry and '
                    .'fails unless the next one covers it.',
                'expiry' => 'As above.',
            ],
            [
                'id' => 'axe-cannot-resolve-navigation-scrolled-out-of-the-sidebar',
                'rule' => 'color-contrast',
                'messageKey' => 'elmPartiallyObscured',
                'node' => null,
                'place' => ['inShellNavigation' => true, 'outsideSidebarScrollBox' => true],
                'why' => "The shell's navigation is longer than the sidebar at the suite's viewport, so its "
                    .'`[data-sidebar="content"]` box scrolls (`overflow: auto`). axe evaluates the items scrolled '
                    .'out of that box, because a reader reaches them by scrolling, and looks for their background in '
                    ."the sidebar's painted panel (`sidebar-inner`, `bg-sidebar`), which is one viewport tall. The "
                    ."item's text box lies past the panel's edge, so the panel does not contain it, and axe reports "
                    .'`elmPartiallyObscured` with the panel as the related node and no ratio. Measured on `/oriel-form` '
                    .'at 1728x1117: the scroll box ends at 1045px, the panel at 1117px, and every reported item starts '
                    .'at 1106px or below. No scan setup removes it honestly: scrolling the box only moves which items '
                    .'are out of it, and a taller viewport would scan a state nobody uses.',
                'falsifier' => 'Matched on what the page recorder measured, not on markup: the node is inside '
                    .'`[data-slot="shell-navigation"]` and its box crosses the top or bottom of the sidebar scroll box '
                    .'when the scan ends. A visible item, or any other sidebar node, that axe cannot resolve fails the '
                    .'suite, and `OrielShellTest` asserts the recorder places the excused items outside the box and a '
                    .'visible item inside it. And the '
                    .'judgment axe deferred is asserted: `OrielShellTest` scrolls the box to its end, scans again, and '
                    .'requires every navigation item axe could not resolve below the box to pass `color-contrast`.',
                'expiry' => 'Retire when the navigation fits the sidebar at the suite viewport, or when axe resolves '
                    .'the background of content scrolled out of a scroll box; the place facts then stop matching and '
                    .'`deadExceptions()` fails until the entry goes.',
            ],
            [
                'id' => 'axe-cannot-judge-a-short-badge-scrolled-out-of-the-sidebar',
                'rule' => 'color-contrast',
                'messageKey' => 'shortTextContent',
                'node' => null,
                'place' => ['inShellNavigation' => true, 'outsideSidebarScrollBox' => true],
                'why' => 'The scrolled out navigation of the entry above, met by a one or two character badge (a '
                    .'navigation count below the scroll box once the Projects group lengthened the navigation, as '
                    .'on `/projects` with the seeded data at 1280). For such a node axe reports `shortTextContent`, '
                    .'"too short to determine", instead of `elmPartiallyObscured`, and again produces no ratio.',
                'falsifier' => 'The place facts of the entry above, and the same assertion: `OrielShellTest` scrolls '
                    .'the box to its end, scans again, and requires every navigation node axe left undecided for '
                    .'either reason below the box to pass `color-contrast`. A short badge in view is outside this entry.',
                'expiry' => 'As the entry above.',
            ],
            [
                'id' => 'axe-cannot-resolve-an-obscuring-background',
                'rule' => 'color-contrast',
                'messageKey' => 'elmPartiallyObscuring',
                'node' => null,
                'why' => 'Another of the same class, again recorded separately: the node partially overlaps others, '
                    .'so axe produces no ratio.',
                'falsifier' => 'As above.',
                'expiry' => 'As above.',
            ],
            [
                'id' => 'axe-reads-a-stacked-label-as-text-around-a-row-link',
                'rule' => 'link-in-text-block',
                'messageKey' => 'bgOverlap',
                'node' => '/data-slot="table-row-link"/',
                'why' => 'In a stacked row the cell is a block holding the column label (`table-cell-label`, a block `div`) '
                    .'above the row link. axe applies `link-in-text-block` to a link when the text around it in its block is '
                    .'longer than the link text. Its walk reads `display` from inline styles only, so the label counts as running '
                    .'text although it sits on its own line, and a name shorter than the label brings the rule in. Measured in '
                    .'`/shop/orders` at 390x844: a name of 7 characters triggers it, the label\'s own 8 do not. The row link '
                    .'carries no underline, so the rule goes on to its colour check, which needs the link\'s background. axe '
                    .'reads that from the elements painted at the link\'s box and reports `bgOverlap` when the top one is not '
                    .'the link itself, and the top one is the link\'s own text, the `span`s the cell content is drawn in inside '
                    .'the `<a>`. It reports no ratio. The same in light and dark, scrolled into view or not.',
                'falsifier' => 'Asserted, not argued: `ShopPhoneLayoutTest` "draws a stacked row link on a line of its own" '
                    .'requires the label to be a block above the link, nothing else in the cell and one line for the link, '
                    .'the topmost element at its centre to be inside the link, the rule to be raised for the short name only '
                    .'(a longer one is the control) and to fail for none, and the link text to pass `color-contrast`. A row link '
                    .'that shares a line with other text, or any `link-in-text-block` finding on a node that is not a row link, '
                    .'is outside this entry and fails the suite.',
                'expiry' => 'Retire when axe tells block siblings by computed display, or resolves a link\'s background through '
                    .'its own descendants; the rule then passes, or the matcher stops matching and `deadExceptions()` fails '
                    .'until the entry goes.',
            ],
            [
                'id' => 'reka-names-a-tag-chip-with-its-own-text',
                'rule' => 'aria-prohibited-attr',
                'messageKey' => 'noRoleSingular',
                'node' => '/data-reka-collection-item|ring-offset-background|data-\[state=active\]:ring-ring/',
                'why' => "reka's `TagsInputItem` renders a roleless `div` carrying `aria-labelledby`, and axe reports "
                    .'that the attribute is not well supported on a generic element — a support question, which is '
                    .'why it needs review rather than fails. The reason it is not a barrier here is specific: the id '
                    ."it references is the chip's OWN visible text node (`reka-tags-input-item-text-*`), so the "
                    ."attribute is redundant. Honoured, it would announce the chip's text; ignored, the text is read "
                    .'anyway. Either way the user hears the same thing.',
                'falsifier' => 'The redundancy is the whole argument, so it is asserted rather than asserted-about: '
                    ."`OrielProjectsTest` checks on the edit screen that a tag chip's label target is a descendant of the chip carrying the chip's own text. If "
                    .'`aria-labelledby` ever points somewhere else, the announcement changes and this entry falls.',
                'expiry' => 'Retire when reka gives the item a role or drops the attribute; the node matcher stops '
                    .'matching and `deadExceptions()` then fails until the entry goes.',
            ],
            [
                'id' => 'axe-cannot-judge-one-letter-initials-under-a-toast',
                'rule' => 'color-contrast',
                'messageKey' => 'shortTextContent',
                'node' => '/data-slot="shell-user-initials"/',
                'why' => "The shell's user menu draws the signed in reader's initials at the top bar's end, where a "
                    .'toast lands over it (on `/oriel-projects` after an export, its reader named with one word, so the '
                    .'initials are one letter). axe cannot resolve the background under the toast and produces no '
                    .'ratio (0), the `bgOverlap` class covered above, but for a single character it names the finding '
                    .'`shortTextContent` instead.',
                'falsifier' => '`OrielShellTest` scans the user menu trigger with no toast over it, a one word reader '
                    .'drawing one letter, and requires the initials to pass `color-contrast`. Two or more letters, or '
                    .'any node besides the initials, is outside this entry.',
                'expiry' => 'Retire when the user menu leaves the toasts\' corner or axe resolves backgrounds through '
                    .'overlapping elements; the matcher then stops matching and `deadExceptions()` fails until the entry goes.',
            ],
        ];
    }

    /**
     * Flatten recorded scans into one entry per node per check.
     *
     * @param  list<array<string, mixed>>  $records
     * @return list<array<string, mixed>>
     */
    public static function findings(array $records): array
    {
        $findings = [];

        foreach ($records as $record) {
            foreach ($record['incomplete'] ?? [] as $finding) {
                foreach ($finding['nodes'] ?? [] as $node) {
                    foreach ($node['checks'] ?? [] as $check) {
                        $findings[] = [
                            'rule' => $finding['id'],
                            'impact' => $finding['impact'] ?? 'none',
                            'messageKey' => $check['messageKey'] ?? '-',
                            'message' => $check['message'] ?? '',
                            'target' => $node['target'] ?? '',
                            'html' => $node['html'] ?? '',
                            'place' => is_array($node['place'] ?? null) ? $node['place'] : null,
                            'url' => $record['url'] ?? '',
                            'theme' => $record['theme'] ?? '',
                            'modalOpen' => (bool) ($record['modalOpen'] ?? false),
                            'chromeHidden' => $record['chromeHidden'] ?? null,
                            'startedWith' => (array) ($record['startedWith'] ?? []),
                        ];
                    }
                }
            }
        }

        return $findings;
    }

    /**
     * @param  array<string, mixed>  $finding
     * @param  array<string, mixed>  $exception
     */
    public static function covers(array $exception, array $finding): bool
    {
        if ($exception['rule'] !== $finding['rule']) {
            return false;
        }

        if ($exception['messageKey'] !== ($finding['messageKey'] ?: '-')) {
            return false;
        }

        if (($exception['modalOpen'] ?? false) && ! $finding['modalOpen']) {
            return false;
        }

        foreach ($exception['place'] ?? [] as $fact => $value) {
            if (($finding['place'][$fact] ?? null) !== $value) {
                return false;
            }
        }

        return $exception['node'] === null
            || preg_match($exception['node'], (string) $finding['html']) === 1;
    }

    /**
     * The gated findings no exception covers.
     *
     * @param  list<array<string, mixed>>  $records
     * @return list<string>
     */
    public static function unexcused(array $records): array
    {
        $unexcused = [];

        foreach (self::findings($records) as $finding) {
            if (! in_array($finding['impact'], self::GATED, true)) {
                continue;
            }

            foreach (self::exceptions() as $exception) {
                if (self::covers($exception, $finding)) {
                    continue 2;
                }
            }

            $unexcused[] = sprintf(
                '%s %s [%s] on %s
    node: %s
    %s
    dialog open: %s at scan start, %s at its end; chrome aria-hidden: %s, %s',
                $finding['impact'],
                $finding['rule'],
                $finding['messageKey'],
                $finding['url'],
                mb_substr((string) $finding['target'], 0, 120),
                $finding['message'],
                self::yesNo($finding['startedWith']['modalOpen'] ?? null),
                self::yesNo($finding['modalOpen']),
                self::yesNo($finding['startedWith']['chromeHidden'] ?? null),
                self::yesNo($finding['chromeHidden']),
            );
        }

        return array_values(array_unique($unexcused));
    }

    private static function yesNo(mixed $value): string
    {
        return match ($value) {
            true => 'yes',
            false => 'no',
            default => 'unrecorded',
        };
    }

    /**
     * Exceptions that covered nothing across a WHOLE run.
     *
     * A stale exception is not harmless: it hides the fact that the shape it
     * described has already changed. This is only meaningful over a full-suite
     * run, so it is checked by `bin/verify-axe-exceptions.php` after the suite,
     * never per test.
     *
     * @param  list<array<string, mixed>>  $records
     * @return list<string>
     */
    public static function deadExceptions(array $records): array
    {
        $findings = self::findings($records);
        $dead = [];

        foreach (self::exceptions() as $exception) {
            foreach ($findings as $finding) {
                if (self::covers($exception, $finding)) {
                    continue 2;
                }
            }

            $dead[] = $exception['id'];
        }

        return $dead;
    }

    /**
     * The scan count a committed ledger records, or null when the file holds
     * none. The ledger's own intro line is the only place that number lives,
     * so it is also the only place a regeneration can be checked against.
     */
    public static function recordedScans(string $ledger): ?int
    {
        if (! is_file($ledger)) {
            return null;
        }

        return preg_match('/^Measured over (\d+) axe scans/m', (string) file_get_contents($ledger), $m) === 1
            ? (int) $m[1]
            : null;
    }

    /**
     * Whether regenerating a ledger over `$scans` scans would replace a wider record with a
     * narrower one. The ledgers in `storage/framework/testing` hold the last run only, one mode,
     * so regenerating after a narrower run (a partial one, or one mode where the committed record
     * measured two) drops every node-hit count while the finding set stays identical, which is
     * why the loss is invisible in the diff's shape and has to be caught on the count.
     *
     * Equal is not narrower: a re-run of the same suite is the ordinary case.
     */
    public static function narrowsLedger(string $ledger, int $scans): bool
    {
        $recorded = self::recordedScans($ledger);

        return $recorded !== null && $scans < $recorded;
    }

    /**
     * The browser test files that call a scan, by class name. A file whose every scan sits in a
     * skipped test would be listed too; none does.
     *
     * @return list<string>
     */
    public static function scanningFiles(string $directory): array
    {
        $files = [];

        foreach (glob($directory.'/*Test.php') ?: [] as $file) {
            if (preg_match('/assertNoAccessibilityIssues\(|assertOpenOverlayAccessible\(/', (string) file_get_contents($file)) === 1) {
                $files[] = basename($file, '.php');
            }
        }

        sort($files);

        return $files;
    }

    /**
     * The expected files the ledgers hold no scan for. A test's scans are the records written
     * since the previous marker, and its marker names its class, so a ledger that lost its head
     * names every file before the loss here, however many scans survive. Each ledger is read on
     * its own: a parallel worker's ledger is its own stream, and scans a crashed worker left
     * without a marker must not be credited to the first test of the next ledger.
     *
     * @param  list<string>  $paths
     * @param  list<string>  $expected
     * @return list<string>
     */
    public static function unevidencedFiles(array $paths, array $expected): array
    {
        $scanned = [];

        foreach ($paths as $path) {
            $pending = 0;

            foreach (is_file($path) ? (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : [] as $line) {
                $decoded = json_decode($line, true);

                if (! is_array($decoded)) {
                    continue;
                }

                if (! isset($decoded['marker'])) {
                    $pending++;

                    continue;
                }

                if ($pending > 0 && is_string($decoded['class'] ?? null)) {
                    $scanned[$decoded['class']] = true;
                }

                $pending = 0;
            }
        }

        return array_values(array_filter($expected, static fn (string $file): bool => ! isset($scanned[$file])));
    }

    /**
     * Every scan in the given ledgers, in ledger order.
     *
     * @param  list<string>  $paths
     * @return list<array<string, mixed>>
     */
    public static function readAll(array $paths): array
    {
        return array_merge([], ...array_map(static fn (string $path): array => self::read($path), $paths));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function read(string $path, int $from = 0): array
    {
        if (! is_file($path)) {
            return [];
        }

        $records = [];

        foreach (array_slice(file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [], $from) as $line) {
            $decoded = json_decode($line, true);

            if (is_array($decoded) && ! isset($decoded['marker'])) {
                $records[] = $decoded;
            }
        }

        return $records;
    }
}
