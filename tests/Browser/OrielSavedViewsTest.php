<?php

use App\Models\SavedView;
use App\Models\User;

/**
 * Saved views, the client half.
 *
 * Applying a view is a navigation, so the URL is the behaviour under test and the DOM is the
 * consequence; saving one is a write, so the request body is the behaviour and the refreshed
 * list is the consequence. The CSRF-bearing save cannot be proven by either Pest layer, so it is
 * clicked live.
 *
 * The probe globals are prefixed `__sv` deliberately: a probe-name collision makes one test
 * read another's captures.
 */
const SV_TRIGGER = '[data-slot="table-saved-views-trigger"]';

const SV_NOTICE = '[data-slot="table-saved-view-notice"]';

/**
 * @return array{owner: User, other: User, views: array<string, SavedView>}
 */
function seedSavedViews(): array
{
    $owner = User::factory()->create(['name' => 'Olive Owner', 'email' => 'owner@example.com', 'role' => 'admin']);
    $other = User::factory()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'role' => 'admin']);
    User::factory()->count(3)->create(['role' => 'member']);

    $make = fn (array $attributes): SavedView => SavedView::create([
        'table_key' => 'members',
        'user_id' => $owner->id,
        'is_default' => false,
        'shared' => false,
        ...$attributes,
    ]);

    return [
        'owner' => $owner,
        'other' => $other,
        'views' => [
            'admins' => $make([
                'label' => 'Admins only',
                'parameters' => ['filter' => ['role' => ['values' => ['admin']]], 'sort' => 'name'],
            ]),
            'trimmed' => $make([
                'label' => 'Trimmed columns',
                'parameters' => ['sort' => 'name'],
                'columns' => [
                    'order' => ['avatar', 'name', 'created_at', 'email', 'role', 'subscribed'],
                    'hidden' => ['role'],
                ],
            ]),
            'legacy' => $make([
                'label' => 'Legacy scoring view',
                // `score` is not a column here at all: the schema drift a stored view cannot
                // prevent, and what the drift contract answers for.
                'parameters' => ['sort' => '-score'],
            ]),
            'shared' => SavedView::create([
                'table_key' => 'members',
                'user_id' => $other->id,
                'label' => 'Team-wide review',
                'parameters' => ['sort' => 'name'],
                'is_default' => false,
                'shared' => true,
            ]),
        ],
    ];
}

/** Captures every request the client makes, on both transports. */
function captureSavedViewRequests(mixed $page): void
{
    $page->script(<<<'JS'
        (function () {
            window.__svSent = [];

            if (!window.__svXhrOpen) {
                window.__svXhrOpen = XMLHttpRequest.prototype.open;
                XMLHttpRequest.prototype.open = function (method, url) {
                    this.__svMethod = method;
                    this.__svUrl = url;
                    return window.__svXhrOpen.apply(this, arguments);
                };
            }

            if (!window.__svXhrSend) {
                window.__svXhrSend = XMLHttpRequest.prototype.send;
                XMLHttpRequest.prototype.send = function (body) {
                    window.__svSent.push({
                        transport: 'xhr',
                        method: String(this.__svMethod || '').toUpperCase(),
                        url: String(this.__svUrl || ''),
                        body: typeof body === 'string' ? body : null,
                    });
                    return window.__svXhrSend.call(this, body);
                };
            }

            if (!window.__svFetch) {
                window.__svFetch = window.fetch;
                window.fetch = function (input, init) {
                    var body = init && init.body;
                    window.__svSent.push({
                        transport: 'fetch',
                        method: String((init && init.method) || 'GET').toUpperCase(),
                        url: String(typeof input === 'string' ? input : (input && input.url) || ''),
                        body: typeof body === 'string' ? body : null,
                    });
                    return window.__svFetch.call(this, input, init);
                };
            }
        })()
    JS);
}

it('paints the menu wide enough that no view name is clipped', function (): void {
    // A track count and a max-width can both pass on an unusable picker. The vendored
    // DropdownMenuContent sizes to the trigger, and at that width these labels render as "Te…"
    // and "U…". So the assertion is the painted relation a reader experiences, not the presence
    // of a menu.
    seedSavedViews();

    $page = visit('/oriel-users?as=owner@example.com')->inLightMode();
    $page->click(SV_TRIGGER)->assertPresent('[data-slot="table-saved-view"]');

    $measured = (array) $page->script(<<<'JS'
        (function () {
            var menu = document.querySelector('[data-slot="table-saved-views"]');
            var trigger = document.querySelector('[data-slot="table-saved-views-trigger"]');
            var labels = [...document.querySelectorAll('[data-slot="table-saved-view"] span')];

            return {
                menu: Math.round(menu.getBoundingClientRect().width),
                trigger: Math.round(trigger.getBoundingClientRect().width),
                clipped: labels.filter(function (s) { return s.scrollWidth > s.clientWidth + 1; }).length,
            };
        })()
    JS);

    expect($measured['clipped'])->toBe(0)
        ->and($measured['menu'])->toBeGreaterThan($measured['trigger']);
});

it('does not make the page scroll sideways at a narrow viewport', function (): void {
    seedSavedViews();

    $page = visit('/oriel-users?as=owner@example.com')->inLightMode()->on()->mobile();
    // The extent is the placed menu's: until reka has positioned it, it parks the menu off screen.
    $page->click(SV_TRIGGER)
        ->assertScript("document.querySelector('[data-slot=\"table-saved-views\"]')?.closest('[data-reka-popper-content-wrapper]')?.style.transform.includes('-200%') === false", true);

    $measured = (array) $page->script(
        '(function () { var d = document.documentElement; return {scroll: d.scrollWidth, client: d.clientWidth}; })()',
    );

    expect($measured['scroll'])->toBe($measured['client']);
});

it('sends the name with the table live query string riding along', function (): void {
    seedSavedViews();

    $page = visit('/oriel-users?as=owner@example.com&sort=-name')->inLightMode();
    captureSavedViewRequests($page);

    $page->click(SV_TRIGGER)
        ->click('[data-slot="table-saved-views-save"]')
        ->type('[data-slot="table-saved-view-label"]', 'My admins')
        ->click('[data-slot="table-saved-view-confirm"]');

    $page->assertScript("window.__svSent.some((call) => call.url.includes('/saved-views'))", true);

    $sent = array_map(static fn (mixed $entry): array => (array) $entry, (array) $page->script('window.__svSent'));
    $save = collect($sent)->first(static fn (array $call): bool => str_contains($call['url'], '/saved-views'));

    expect($save)->not->toBeNull()
        ->and($save['method'])->toBe('POST')
        // The ride-along: the reader's live sort is on the URL, which is how the server captures
        // the state they were actually looking at.
        ->and($save['url'])->toContain('sort=-name')
        ->and($save['body'])->toContain('My admins');

    // And the consequence: the round trip put the new view in the list.
    $page->assertSee('My admins');

    expect(SavedView::query()->where('label', 'My admins')->firstOrFail()->parameters['sort'])->toBe('-name');
});

it('passes accessibility with the picker closed, in both modes', function (): void {
    seedSavedViews();

    visit('/oriel-users?as=owner@example.com')->inLightMode()->assertNoAccessibilityIssues();
    visit('/oriel-users?as=owner@example.com')->inDarkMode()->assertNoAccessibilityIssues();
});

it('passes accessibility with the picker OPEN and the drift notice showing, in both modes', function (): void {
    // The states a reader actually reaches, not just the default render. The picker is a non-modal
    // DropdownMenu for exactly this reason: a modal one aria-hides the toolbar behind it and
    // cannot pass.
    ['views' => $views] = seedSavedViews();

    foreach (['inLightMode', 'inDarkMode'] as $mode) {
        withoutMotion(visit('/oriel-users?as=owner@example.com&view='.$views['legacy']->id)->{$mode}())
            ->assertPresent(SV_NOTICE)
            ->click(SV_TRIGGER)
            ->assertPresent('[data-slot="table-saved-views"]')
            ->assertNoAccessibilityIssues();
    }
});

// The falsifier for the needs-review gate's `controlsWithinPopup` exception
// (Tests\Support\AxeIncompleteGate). That entry excuses axe declining to resolve `aria-controls`
// under `aria-haspopup`, and it is only defensible while the sibling reason on the same rule still
// bites. This asserts the sibling: every idref the open picker renders must resolve to an element
// that exists.
//
// It is a regression test as much as a falsifier: reka's MenuGroup pointing `aria-labelledby` at
// an id no element carries is a critical `aria-valid-attr-value` that a violations-only gate never
// reports, because a dangling idref is needs-review, not a violation.
it('resolves every idref the open picker renders (the dangling-idref regression)', function (): void {
    ['views' => $views] = seedSavedViews();

    $page = withoutMotion(visit('/oriel-users?as=owner@example.com&view='.$views['legacy']->id))
        ->click(SV_TRIGGER)
        ->assertPresent('[data-slot="table-saved-views"]');

    $dangling = $page->script(<<<'JS'
        Array.from(document.querySelectorAll('[data-slot="table-saved-views"] [aria-labelledby], [data-slot="table-saved-views"][aria-labelledby]'))
            .flatMap(function (el) {
                return el.getAttribute('aria-labelledby').split(/\s+/).filter(Boolean).map(function (id) {
                    return document.getElementById(id) === null ? el.getAttribute('data-slot') + ' -> ' + id : null;
                });
            })
            .filter(Boolean)
    JS);

    // Assert the probe saw something first, so this cannot pass vacuously on a
    // picker that rendered no idref at all.
    $labelled = $page->script(
        'document.querySelectorAll(\'[data-slot="table-saved-views"] [aria-labelledby], [data-slot="table-saved-views"][aria-labelledby]\').length'
    );

    expect($labelled)->toBeGreaterThan(0, 'The open picker rendered no aria-labelledby at all, so this test proves nothing.');
    expect($dangling)->toBeEmpty();
});

it('passes accessibility with the save dialog open, in both modes', function (): void {
    seedSavedViews();

    foreach (['inLightMode', 'inDarkMode'] as $mode) {
        withoutMotion(visit('/oriel-users?as=owner@example.com')->{$mode}())
            ->click(SV_TRIGGER)
            ->click('[data-slot="table-saved-views-save"]')
            ->assertPresent('[data-slot="table-saved-view-dialog"]')
            ->assertNoAccessibilityIssues();
    }
});

it('draws the columns of a view applied from the picker, without a reload', function (): void {
    seedSavedViews();
    $headers = '[...document.querySelectorAll("thead th")].filter((th) => th.offsetWidth > 0).map((th) => th.textContent.trim()).filter(Boolean)';

    $page = withoutMotion(visit('/oriel-users?as=owner@example.com'))->assertSee('Olive Owner');
    $before = $page->script($headers);
    $page->script('window.__svSamePage = true');

    expect($before)->toContain('Role');

    $page->click(SV_TRIGGER)->click('[data-slot="table-saved-view"]:has-text("Trimmed columns")');
    eventually(fn () => expect($page->script($headers))->not->toContain('Role'));

    $after = $page->script($headers);

    expect(array_search('Created at', $after, true))->toBeLessThan(array_search('Email', $after, true))
        ->and($page->script('window.__svSamePage === true'))->toBeTrue();
    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});
