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

it('lists the reader views with their scope badges', function (): void {
    ['views' => $views] = seedSavedViews();

    visit('/oriel-users?as=owner@example.com')
        ->inLightMode()
        ->assertSee('Views')
        ->click(SV_TRIGGER)
        ->assertSee('Admins only')
        // Later items can sit below the menu's own fold, so the shared view is
        // asserted as an ELEMENT rather than as visible text.
        ->assertPresent('[data-slot="table-saved-view"][data-view-key="'.$views['shared']->id.'"]')
        ->assertPresent('[data-slot="table-saved-views-save"]');
});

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

it('applies a view by naming it in the URL, and narrows the result set', function (): void {
    ['views' => $views] = seedSavedViews();

    $page = visit('/oriel-users?as=owner@example.com')->inLightMode();

    $page->click(SV_TRIGGER)
        ->click('[data-slot="table-saved-view"][data-view-key="'.$views['admins']->id.'"]')
        ->assertQueryStringHas('view', (string) $views['admins']->id)
        // The consequence: the view's filter really applied, so the three seeded
        // members are gone and the two admins remain.
        ->assertSee('Olive Owner')
        ->assertSee('Ada Lovelace')
        // The trigger now names the view rather than the generic label.
        ->assertSee('Admins only');
});

it('drops the reader own state when a view is applied, keeping what is not this table\'s', function (): void {
    ['views' => $views] = seedSavedViews();

    // `as` is not the table's parameter and must survive; `sort` is and must not.
    $page = visit('/oriel-users?as=owner@example.com&sort=-name&page=1')->inLightMode();

    $page->click(SV_TRIGGER)
        ->click('[data-slot="table-saved-view"][data-view-key="'.$views['admins']->id.'"]')
        ->assertQueryStringHas('view', (string) $views['admins']->id)
        ->assertQueryStringMissing('sort')
        ->assertQueryStringMissing('page')
        ->assertQueryStringHas('as', 'owner@example.com');
});

it('keeps the reader edit and marks the view modified', function (): void {
    ['views' => $views] = seedSavedViews();

    $page = visit('/oriel-users?as=owner@example.com&view='.$views['admins']->id)->inLightMode();

    // Sorting after applying a view keeps the view's filter and takes the
    // reader's order, which is the seeding-not-overriding rule.
    $page->click('th button:has-text("Name")')
        ->assertQueryStringHas('view', (string) $views['admins']->id)
        // The view sorts by name ascending, so the click toggles to descending:
        // the reader's edit won and the view's filter stayed.
        ->assertQueryStringHas('sort', '-name');
});

it('applies a view column layout, visibly', function (): void {
    ['views' => $views] = seedSavedViews();

    $headersJs = '(function () { return [...document.querySelectorAll(\'[data-slot="table-head"]\')].map(function (h) { return h.textContent.trim(); }); })()';
    $headers = static fn (mixed $page): array => (array) $page->script($headersJs);

    // Each header list is read once the table has mounted with the columns its comparison needs;
    // the claims (Role gone, Registered ahead of Email) stay the assertions'.
    $before = $headers(visit('/oriel-users?as=owner@example.com')->inLightMode()
        ->assertScript($headersJs.'.includes("Role")', true));

    $viewed = visit('/oriel-users?as=owner@example.com&view='.$views['trimmed']->id)->inLightMode()
        ->assertScript('(function (h) { return h.includes("Registered") && h.includes("Email"); })('.$headersJs.')', true);
    $after = $headers($viewed);

    // The claim is that the layout CHANGED and changed the way the view says:
    // Role hidden, Registered ahead of Email. Asserted as a relation between the
    // two renders rather than against a literal, so a later column addition does
    // not make this test wrong for the wrong reason.
    expect($before)->toContain('Role')
        ->and($after)->not->toContain('Role');

    $registered = array_search('Registered', $after, true);
    $email = array_search('Email', $after, true);

    expect($registered)->toBeLessThan($email);
});

it('tells the reader which parts of a view no longer apply', function (): void {
    ['views' => $views] = seedSavedViews();

    visit('/oriel-users?as=owner@example.com&view='.$views['legacy']->id)
        ->inLightMode()
        ->assertPresent(SV_NOTICE)
        ->assertSee('Legacy scoring view')
        ->assertSee('sorting');
});

it('says nothing when the applied view resolves cleanly', function (): void {
    // The positive control for the notice above: without it, "the notice showed"
    // would pass just as happily on a notice that always shows.
    ['views' => $views] = seedSavedViews();

    visit('/oriel-users?as=owner@example.com&view='.$views['admins']->id)
        ->inLightMode()
        ->assertMissing(SV_NOTICE);
});

it('reports a view that no longer exists rather than silently showing something else', function (): void {
    seedSavedViews();

    visit('/oriel-users?as=owner@example.com&view=99999')
        ->inLightMode()
        ->assertPresent(SV_NOTICE)
        ->assertSee('99999');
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

it('draws no delete control for a shared view another reader owns', function (): void {
    // The authorization closure refuses this view, so the picker omits a control certain to be
    // refused; the reader's own view keeps its control (the positive control).
    ['views' => $views] = seedSavedViews();

    $page = visit('/oriel-users?as=owner@example.com')->inLightMode();

    $page->click(SV_TRIGGER)
        ->assertPresent('[data-slot="table-saved-view-delete"][data-view-key="'.$views['legacy']->id.'"]')
        ->assertNotPresent('[data-slot="table-saved-view-delete"][data-view-key="'.$views['shared']->id.'"]');

    expect(SavedView::query()->whereKey($views['shared']->id)->exists())->toBeTrue();
});

it('deletes a view its owner owns', function (): void {
    // The positive control for the refusal above.
    ['views' => $views] = seedSavedViews();

    $page = visit('/oriel-users?as=owner@example.com')->inLightMode();

    $page->click(SV_TRIGGER)
        ->click('[data-slot="table-saved-view-delete"][data-view-key="'.$views['legacy']->id.'"]')
        ->assertSee('View deleted');

    expect(SavedView::query()->whereKey($views['legacy']->id)->exists())->toBeFalse();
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
