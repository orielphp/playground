<?php

declare(strict_types=1);

use App\Models\Project;

// The responsive table, measured rather than looked at. Every assertion about what a width
// draws reads painted geometry: a hidden column's anchor is still in the DOM and still passes a
// presence assertion, painted 0 by 0 and absent from the accessibility tree, which is the
// failure this feature exists to rule out.

function seedResponsiveProjects(): void
{
    foreach ([
        ['name' => 'Alpha', 'code' => 'AL-01', 'status' => 'active', 'due_date' => '2026-11-01', 'budget' => 1000, 'description' => 'The first project'],
        ['name' => 'Bravo', 'code' => 'BR-02', 'status' => 'planned', 'due_date' => '2026-12-01', 'budget' => 4000, 'description' => 'The second project'],
        ['name' => 'Charlie', 'code' => 'CH-03', 'status' => 'done', 'due_date' => '2027-01-01', 'budget' => 2500, 'description' => 'The third project'],
    ] as $attributes) {
        Project::factory()->create($attributes);
    }
}

function responsivePage(int $width, string $path = '/oriel-responsive', string $mode = 'light', bool $seed = true)
{
    if ($seed) {
        seedResponsiveProjects();
    }

    return resizeAndSettle(withoutMotion(visit($path)->{$mode === 'dark' ? 'inDarkMode' : 'inLightMode'}()), $width);
}

/**
 * The column keys a width draws, from the header cells or, stacked, from the first row's labels.
 */
const RESPONSIVE_DRAWN_KEYS = <<<'JS'
    (function () {
        var headers = Array.from(document.querySelectorAll('th[data-oriel-col-key]')).map(function (th) { return th.getAttribute('data-oriel-col-key'); });
        if (headers.length > 0) { return { mode: 'headed', keys: headers }; }
        var row = document.querySelector('tbody tr[data-oriel-row-key]');
        return { mode: 'stacked', keys: Array.from(row.querySelectorAll('[data-slot="table-cell-label"]')).map(function (label) { return label.textContent.trim(); }) };
    })()
    JS;

it('draws the columns each breakpoint allows', function (int $width, string $mode, array $keys) {
    $drawn = responsivePage($width)->script(RESPONSIVE_DRAWN_KEYS);

    expect($drawn)->toBe(['mode' => $mode, 'keys' => $keys]);
})->with([
    'phone, stacked, only what has arrived' => [390, 'stacked', ['Code', 'Project']],
    'at sm the status arrives, the table is a table again' => [700, 'headed', ['code', 'name', 'status']],
    'at md the code leaves and the due date arrives' => [900, 'headed', ['name', 'status', 'due_date']],
    'at lg the budget arrives' => [1100, 'headed', ['name', 'status', 'due_date', 'budget']],
    'at xl the description arrives' => [1400, 'headed', ['name', 'status', 'due_date', 'budget', 'description']],
]);

it('keeps the row link painted and reachable at every width, on the first text column that is drawn', function (int $width, string $firstLink) {
    $links = responsivePage($width)->script(<<<'JS'
        Array.from(document.querySelectorAll('tbody a')).map(function (a) {
            var box = a.getBoundingClientRect();
            var visible = true;
            for (var el = a; el; el = el.parentElement) {
                if (getComputedStyle(el).display === 'none') { visible = false; }
            }
            return { text: a.textContent.trim(), painted: box.width > 0 && box.height > 0, visible: visible, offsetParent: a.offsetParent !== null };
        })
        JS);

    // One link per row, each one painted: the stranded version has the same three links in the DOM
    // with a 0 by 0 box, so the count alone would pass it.
    expect($links)->toHaveCount(3)
        ->and(array_column($links, 'painted'))->toBe([true, true, true])
        ->and(array_column($links, 'visible'))->toBe([true, true, true])
        ->and(array_column($links, 'offsetParent'))->toBe([true, true, true])
        ->and($links[0]['text'])->toBe($firstLink);
})->with([
    'phone: the code is the first text column drawn' => [390, 'AL-01'],
    'sm: still the code' => [700, 'AL-01'],
    'md: the code has left, the name takes the link' => [900, 'Alpha'],
    'xl: the name' => [1400, 'Alpha'],
]);

it('is an ordinary table from sm up: header cells over their cells, nothing overflowing', function () {
    $geometry = responsivePage(1400)->script(<<<'JS'
        (function () {
            var table = document.querySelector('table');
            var heads = Array.from(table.querySelectorAll('th[data-oriel-col-key]'));
            var row = table.querySelector('tbody tr[data-oriel-row-key]');
            var cells = Array.from(row.querySelectorAll('td'));
            var firstData = cells.length - heads.length;
            return {
                rowDisplay: getComputedStyle(row).display,
                theadDisplay: getComputedStyle(table.querySelector('thead')).display,
                aligned: heads.every(function (th, i) { return Math.abs(th.getBoundingClientRect().left - cells[firstData + i].getBoundingClientRect().left) < 1.5; }),
                labels: document.querySelectorAll('[data-slot="table-cell-label"]').length,
                headerBlock: document.querySelectorAll('[data-slot="table-layout-header"]').length,
                pageFits: document.documentElement.scrollWidth <= window.innerWidth,
            };
        })()
        JS);

    expect($geometry)->toBe(['rowDisplay' => 'table-row', 'theadDisplay' => 'table-header-group', 'aligned' => true, 'labels' => 0, 'headerBlock' => 0, 'pageFits' => true]);
});

it('stacks below sm: block rows of label over value, the controls above the body, nothing overflowing', function () {
    $geometry = responsivePage(390)->script(<<<'JS'
        (function () {
            var table = document.querySelector('table');
            var row = table.querySelector('tbody tr[data-oriel-row-key]');
            var rowBox = row.getBoundingClientRect();
            var cells = Array.from(row.querySelectorAll('td')).filter(function (cell) { return cell.querySelector('[data-slot="table-cell-label"]'); });
            var pairs = cells.map(function (cell) {
                var label = cell.querySelector('[data-slot="table-cell-label"]').getBoundingClientRect();
                var value = cell.querySelector('a, span, div:not([data-slot="table-cell-label"])').getBoundingClientRect();
                return { above: label.bottom <= value.top + 2, left: Math.round(cell.getBoundingClientRect().left), width: Math.round(cell.getBoundingClientRect().width) };
            });
            var box = row.querySelector('[data-slot="table-select-row"]').getBoundingClientRect();
            var header = document.querySelector('[data-slot="table-layout-header"]').getBoundingClientRect();
            return {
                rowDisplay: getComputedStyle(row).display,
                cellDisplay: getComputedStyle(cells[0]).display,
                heads: table.querySelectorAll('tr:not([data-slot="table-stacked-header-row"]) > th').length,
                above: pairs.map(function (p) { return p.above; }),
                oneColumn: new Set(pairs.map(function (p) { return p.left; })).size === 1,
                wide: pairs.every(function (p) { return p.width >= rowBox.width - 48; }),
                checkboxInCorner: box.right <= rowBox.right && box.right > rowBox.right - 56 && box.top >= rowBox.top && box.top < rowBox.top + 32,
                controlsAbove: header.bottom <= table.getBoundingClientRect().top + 1,
                pageFits: document.documentElement.scrollWidth <= window.innerWidth,
            };
        })()
        JS);

    expect($geometry)->toBe([
        'rowDisplay' => 'block',
        'cellDisplay' => 'block',
        'heads' => 0,
        'above' => [true, true],
        'oneColumn' => true,
        'wide' => true,
        'checkboxInCorner' => true,
        'controlsAbove' => true,
        'pageFits' => true,
    ]);
});

it('switches between the two layouts as the window is resized, with no reload', function () {
    $page = responsivePage(1400);

    expect($page->script('document.querySelectorAll("th[data-oriel-col-key]").length'))->toBe(5);

    resizeAndSettle($page, 390);

    expect($page->script('document.querySelectorAll("th[data-oriel-col-key]").length'))->toBe(0)
        ->and($page->script('document.querySelectorAll("[data-slot=\"table-cell-label\"]").length > 0'))->toBeTrue();

    resizeAndSettle($page, 1400);

    expect($page->script('document.querySelectorAll("th[data-oriel-col-key]").length'))->toBe(5)
        ->and($page->script('document.querySelectorAll("[data-slot=\"table-cell-label\"]").length'))->toBe(0);
});

it('leaves the sort to the server: a column the screen took off still orders the rows', function (int $width) {
    // Budget is off the screen at both widths. 4000 > 2500 > 1000, so a descending sort on it reads
    // Bravo, Charlie, Alpha, and the order cannot come from anything drawn.
    seedResponsiveProjects();

    $page = resizeAndSettle(withoutMotion(visit('/oriel-responsive?sort=-budget')->inLightMode()), $width);

    $names = $page->script('Array.from(document.querySelectorAll("tbody tr[data-oriel-row-key] a")).map(function (a) { return a.textContent.trim(); })');
    $budgetColumn = $page->script('document.querySelectorAll("th[data-oriel-col-key=\"budget\"]").length');

    expect($budgetColumn)->toBe(0)
        ->and($names)->toBe($width === 390 ? ['BR-02', 'CH-03', 'AL-01'] : ['Bravo', 'Charlie', 'Alpha']);
})->with([390, 900]);

it('keeps the sort choice above a stacked table offering a column the screen took off', function () {
    $page = responsivePage(390);
    $page->click('[data-slot="table-layout-header"] [data-slot="table-sort-column"]')
        ->assertVisible('[role="option"]:has-text("Budget")');

    $options = $page->script('Array.from(document.querySelectorAll(\'[role="option"]\')).map(function (o) { return o.textContent.trim(); })');

    // Budget and Due are off the screen at 390 and still sortable.
    expect($options)->toContain('Budget')->toContain('Due')->toContain('Project');
});

it('drops a total with its column and keeps it for a column that is drawn', function () {
    // 1000 + 4000 + 2500 is 7,500, the budget's footer value.
    $wide = responsivePage(1100)->script('document.querySelector("tfoot").textContent');
    $narrow = responsivePage(900, seed: false)->script('document.querySelector("tfoot") === null ? "" : document.querySelector("tfoot").textContent');

    expect($wide)->toContain('7,500')
        ->and($narrow)->not->toContain('7,500');
});

it('never stores what the screen decided, and keeps what the reader chose', function () {
    $page = responsivePage(1400);

    $page->click('[data-slot="table-column-manager-trigger"]');
    $page->click('[aria-label="Toggle Description"]')
        ->assertAttribute('[aria-label="Toggle Description"]', 'aria-checked', 'false');
    $page->click('[data-slot="table-column-manager-apply"]')
        ->assertScript('document.querySelectorAll(\'th[data-oriel-col-key="description"]\').length', 0);

    $stored = fn () => $page->script(<<<'JS'
        (function () {
            var key = Object.keys(localStorage).filter(function (k) { return k.indexOf('oriel:columns:') === 0; })[0];
            return key === undefined ? null : JSON.parse(localStorage.getItem(key)).hidden;
        })()
        JS);

    eventually(fn () => expect($stored())->toBe(['description']));

    // The settled signal for the negative below: the phone's layout has been drawn.
    resizeAndSettle($page, 390)->assertScript('document.querySelectorAll("th[data-oriel-col-key]").length', 0);

    // Code, status, due date and budget are each off the screen at one width or the other, and
    // none of it reached the reader's stored preference.
    expect($stored())->toBe(['description']);
});

it('passes axe at both widths in both modes, stacked and not', function (string $mode, int $width) {
    responsivePage($width, '/oriel-responsive', $mode)
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
})->with(['light', 'dark'])->with([390, 1400]);

describe('the grid of cards', function (): void {
    it('draws one column on a phone, two from md and three from xl', function (int $width, int $tracks) {
        $drawn = responsivePage($width, '/oriel-responsive-cards')->script(<<<'JS'
            (function () {
                var list = document.querySelector('[data-slot="table-layout-list"]');
                var cards = Array.from(list.querySelectorAll('[data-slot="table-layout-row"]'));
                var first = cards[0].getBoundingClientRect();
                return {
                    tracks: getComputedStyle(list).gridTemplateColumns.split(' ').length,
                    display: getComputedStyle(list).display,
                    cards: cards.length,
                    sideBySide: cards.filter(function (card) { return Math.abs(card.getBoundingClientRect().top - first.top) < 2; }).length,
                    pageFits: document.documentElement.scrollWidth <= window.innerWidth,
                };
            })()
            JS);

        expect($drawn['display'])->toBe('grid')
            ->and($drawn['tracks'])->toBe($tracks)
            ->and($drawn['sideBySide'])->toBe(min($tracks, $drawn['cards']))
            ->and($drawn['pageFits'])->toBeTrue();
    })->with([[390, 1], [900, 2], [1400, 3]]);

    it('paints each record as a card, and takes the status stack off below lg', function () {
        $seeded = false;
        $cards = function (int $width) use (&$seeded) {
            $page = responsivePage($width, '/oriel-responsive-cards', seed: ! $seeded);
            $seeded = true;

            return $page->script(<<<'JS'
            (function () {
                var card = document.querySelector('[data-slot="table-layout-row"]');
                var style = getComputedStyle(card);
                return {
                    radius: parseFloat(style.borderTopLeftRadius) >= 12,
                    padded: parseFloat(style.paddingLeft) >= 16,
                    ring: style.boxShadow !== 'none',
                    status: card.querySelectorAll('[data-oriel-col-key="status"]').length,
                };
            })()
            JS);
        };

        expect($cards(1400))->toBe(['radius' => true, 'padded' => true, 'ring' => true, 'status' => 1]);
        expect($cards(900))->toBe(['radius' => true, 'padded' => true, 'ring' => true, 'status' => 0]);
    });

    it('keeps the row link painted when its column is not the one the screen took off', function () {
        $links = responsivePage(900, '/oriel-responsive-cards')->script(<<<'JS'
            Array.from(document.querySelectorAll('[data-slot="table-layout-row"] a')).map(function (a) {
                var box = a.getBoundingClientRect();
                return { text: a.textContent.trim(), painted: box.width > 0 && box.height > 0 };
            })
            JS);

        expect(array_column($links, 'painted'))->toBe([true, true, true])
            ->and($links[0]['text'])->toBe('Alpha');
    });

    // R3-06: a card grid draws the selection cap a headed table draws. Three cards and a cap of two, so the
    // page checkbox is refused from the start and a third card's once two are ticked, each naming why.
    it('refuses the page checkbox and a third card\'s checkbox at the cap, naming the cap on each, and scans clean', function (string $mode) {
        $page = responsivePage(1400, '/oriel-responsive-cards', $mode);
        $state = <<<'JS'
            (function () {
                var page = document.querySelector('[data-slot="table-select-page"]');
                var cards = Array.from(document.querySelectorAll('[data-slot="table-layout-row"] [data-slot="table-select-row"]'));
                var refused = function (box) { return box.disabled || box.getAttribute('aria-disabled') === 'true' || box.hasAttribute('data-disabled'); };
                return {
                    page: refused(page), pageTitle: page.getAttribute('title'),
                    cards: cards.map(refused), titles: cards.map(function (box) { return box.getAttribute('title'); }),
                    checked: cards.map(function (box) { return box.getAttribute('aria-checked') === 'true' || box.getAttribute('data-state') === 'checked'; }),
                };
            })()
            JS;

        // The positive control: below the cap every card's checkbox takes a click.
        expect($page->script($state)['cards'])->toBe([false, false, false])
            ->and($page->script($state)['page'])->toBeTrue()
            ->and($page->script($state)['pageTitle'])->toContain('2');

        $page->click('[data-slot="table-layout-row"]:has-text("Alpha") [data-slot="table-select-row"]')
            ->click('[data-slot="table-layout-row"]:has-text("Bravo") [data-slot="table-select-row"]');
        eventually(fn () => expect($page->script($state)['checked'])->toBe([true, true, false]));

        $drawn = $page->script($state);

        expect($drawn['cards'])->toBe([false, false, true])
            ->and($drawn['titles'][2])->toContain('2')
            ->and($drawn['titles'][0])->toBeNull();
        $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
    })->with(['light', 'dark']);

    it('passes axe at both widths in both modes', function (string $mode, int $width) {
        responsivePage($width, '/oriel-responsive-cards', $mode)
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    })->with(['light', 'dark'])->with([390, 1400]);
});
