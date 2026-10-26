<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;

// A reactive form's state belongs to that form alone.
//
// Two properties. (a) A request the form did not send must not rebuild the envelope from the
// forms' defaults, or a field the reader's own choice revealed disappears while the control that
// revealed it still shows the choice, and what the reader typed into it is replaced by its seed
// when it comes back. (b) A re-evaluation must not hand the posting form's state to every reactive
// form on the page, or typing in one form hides a field another form's reader revealed.
//
// Each test asserts the property the reader sees, the revealed field and what was typed in it, and
// samples it every 40ms across the request, because a fix that only re-asks after the rebuild
// would still flash the field away. The fix is a change in the requests the client makes, so each
// test also reads the re-evaluation's own body and partial.

const FSI_PROBE_JS = <<<'JS'
    window.__fsi = [];
    if (!window.__fsiProbe) {
        window.__fsiProbe = true;
        const open = XMLHttpRequest.prototype.open;
        const setHeader = XMLHttpRequest.prototype.setRequestHeader;
        const send = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.open = function (method, url) {
            const entry = { method: String(method).toUpperCase(), url: String(url), only: null, body: null };
            this.__fsi = entry;
            // Done a task after the request ends, past the microtasks that apply its answer, so a
            // request that answer sets off is already in the list when this one reads done.
            this.addEventListener('loadend', () => setTimeout(() => { entry.done = true; }));
            return open.apply(this, arguments);
        };
        XMLHttpRequest.prototype.setRequestHeader = function (name, value) {
            if (this.__fsi && String(name).toLowerCase() === 'x-inertia-partial-data') this.__fsi.only = value;
            return setHeader.call(this, name, value);
        };
        XMLHttpRequest.prototype.send = function (body) {
            if (this.__fsi) {
                this.__fsi.body = typeof body === 'string' ? body : null;
                window.__fsi.push(this.__fsi);
            }
            return send.call(this, body);
        };
    }
JS;

/**
 * Samples one labelled field every 40ms: whether it is on the page and what its
 * input holds.
 */
function fsiStartSampling(mixed $page, string $label): void
{
    $page->script('(() => {
        window.__fsiSamples = [];
        if (window.__fsiTimer) clearInterval(window.__fsiTimer);
        window.__fsiTimer = setInterval(function () {
            const l = Array.from(document.querySelectorAll("label")).find((el) => el.textContent.replace(/\*/g, "").trim() === '.json_encode($label).');
            const input = l ? document.getElementById(l.htmlFor) : null;
            window.__fsiSamples.push({ present: input !== null, value: input === null ? null : input.value });
        }, 40);
    })()');
}

/**
 * @return list<array{present: bool, value: ?string}>
 */
function fsiStopSampling(mixed $page): array
{
    // One more sample than now, so the settled state itself is in the recording.
    $page->assertScript('window.__fsiSamples.length > '.(int) $page->script('window.__fsiSamples.length'), true);

    return array_map(
        static fn (mixed $sample): array => (array) $sample,
        (array) $page->script('(() => { clearInterval(window.__fsiTimer); window.__fsiTimer = null; return window.__fsiSamples; })()'),
    );
}

/**
 * @return list<array{method: string, url: string, only: ?string, body: ?string}>
 */
function fsiReevaluations(mixed $page): array
{
    return array_values(array_filter(
        array_map(static fn (mixed $entry): array => (array) $entry, (array) $page->script('window.__fsi')),
        static fn (array $request): bool => $request['method'] === 'POST' && str_contains($request['url'], '/_oriel/reactive'),
    ));
}

/**
 * Waits until the page has sent at least `$count` re-evaluations matching `$matching` and every
 * request it sent has been answered: the request list is settled.
 */
function fsiAwaitSettled(mixed $page, int $count = 0, string $matching = ''): void
{
    $page->assertScript(sprintf(
        "window.__fsi.filter((r) => r.method === 'POST' && r.url.includes('/_oriel/reactive') && (r.body || '').includes(%s)).length >= %d && window.__fsi.every((r) => r.done === true)",
        json_encode($matching),
        $count,
    ), true);
}

/** The input a label names: Oriel's inputs are keyed by `useId()`, not by name. */
function fsiInput(mixed $page, string $label): string
{
    $id = $page->script('(() => { const l = Array.from(document.querySelectorAll("label")).find((el) => el.textContent.replace(/\*/g, "").trim() === '.json_encode($label).'); return l ? l.htmlFor : null; })()');

    return '[id="'.$id.'"]';
}

function fsiSeedDeferLoading(): void
{
    $project = Project::factory()->create(['name' => 'Wire protocol v2', 'status' => 'active', 'budget' => 120000, 'is_featured' => true]);
    Project::factory()->create(['name' => 'Renderer audit', 'status' => 'planned', 'budget' => 64500, 'is_featured' => false]);
    Project::factory()->create(['name' => 'Docs sweep', 'status' => 'done', 'budget' => 9000, 'is_featured' => false]);

    Task::factory()->count(3)->create(['project_id' => $project->id, 'done' => false]);
}

/**
 * For the rebuilds below. The reveal was the form's first request; the rebuild it did not send was
 * answered by exactly one more, the form asking for itself alone, naming no field and carrying
 * what the reader holds.
 */
function fsiAssertTheFormAskedForItselfOnce(mixed $page): void
{
    $reevaluations = fsiReevaluations($page);

    expect($reevaluations)->toHaveCount(2)
        ->and(array_column($reevaluations, 'only'))->toBe(['formScope', 'formScope'])
        ->and(json_decode((string) $reevaluations[0]['body'], true)['_oriel_reactive'])->toMatchArray([
            'form' => '/oriel-defer-loading',
            'updated' => 'scope',
            // The reason field was not on the page when the choice was sent.
            'state' => ['scope' => 'featured'],
        ])
        ->and(json_decode((string) $reevaluations[1]['body'], true)['_oriel_reactive'])->toMatchArray([
            'form' => '/oriel-defer-loading',
            'updated' => null,
            'state' => ['scope' => 'featured', 'reason' => 'For the board pack'],
        ]);
}

/** The defer-loading demo with "Featured only" chosen and a reason typed into the field it revealed. */
function fsiRevealReason(): mixed
{
    fsiSeedDeferLoading();

    $page = resizeAndSettle(withoutMotion(visit('/oriel-defer-loading')->inLightMode()), 1280, 900)->assertSee('Wire protocol v2');

    $page->script(FSI_PROBE_JS);

    $page->click('[data-oriel-select="scope"]')
        ->click('[role="option"] >> text="Featured only"')
        ->assertSee('Why featured only?');

    $page->fill(fsiInput($page, 'Why featured only?'), 'For the board pack');

    return $page;
}

// ---------------------------------------------------------------------------
// (a) A request the form did not send leaves what the reader revealed alone
// ---------------------------------------------------------------------------

it('keeps a revealed field and what was typed in it through a table sort beside the form', function () {
    $page = fsiRevealReason();

    fsiStartSampling($page, 'Why featured only?');

    $page->click('th button:has-text("Budget")')->assertQueryStringHas('sort', 'budget');
    fsiAwaitSettled($page, 2);

    $samples = fsiStopSampling($page);

    // The state the reader described: the field is still there, holding what
    // was typed, and it never left, not even for the length of one round trip.
    expect($samples)->not->toBeEmpty()
        ->and(array_values(array_filter($samples, static fn (array $sample): bool => ! $sample['present'] || $sample['value'] !== 'For the board pack')))->toBe([])
        ->and($page->script('document.querySelector(\'[data-oriel-select="scope"]\').innerText'))->toContain('Featured only')
        // The positive control that the sort really rebuilt the page beside it.
        ->and($page->script('document.querySelector(\'[data-slot="table-body"] tr td:nth-child(2)\').innerText'))->toBe('Docs sweep');

    fsiAssertTheFormAskedForItselfOnce($page);
});

it('asks for itself once, keeping the revealed field meanwhile, when the rebuild changed the form', function () {
    $page = fsiRevealReason();

    $page->assertSee('1 of 3 projects are featured.');

    // Someone else features a project while this reader holds the form, so
    // the next rebuild of the page draws a different form: its count moved.
    Project::query()->where('name', 'Renderer audit')->update(['is_featured' => true]);

    fsiStartSampling($page, 'Why featured only?');

    $page->click('th button:has-text("Budget")')->assertQueryStringHas('sort', 'budget');
    $page->assertSee('2 of 3 projects are featured.');
    fsiAwaitSettled($page, 2);

    $samples = fsiStopSampling($page);

    // The revealed field and its value never left, and the count the server
    // now draws arrived through the form's own answer.
    expect($samples)->not->toBeEmpty()
        ->and(array_values(array_filter($samples, static fn (array $sample): bool => ! $sample['present'] || $sample['value'] !== 'For the board pack')))->toBe([]);

    fsiAssertTheFormAskedForItselfOnce($page);
});

it('keeps a revealed field through a deferred section outside the form arriving', function () {
    $page = fsiRevealReason();

    fsiStartSampling($page, 'Why featured only?');

    // The section's follow-up is a partial reload of the envelope: a request
    // this form did not send, rebuilding it beside the section it fills.
    $page->script('document.querySelector("[data-oriel-withheld]").scrollIntoView()');
    $page->assertSee('Open tasks');
    fsiAwaitSettled($page, 2);

    $samples = fsiStopSampling($page);

    expect($samples)->not->toBeEmpty()
        ->and(array_values(array_filter($samples, static fn (array $sample): bool => ! $sample['present'] || $sample['value'] !== 'For the board pack')))->toBe([])
        ->and($page->script('document.querySelector(\'[data-oriel-select="scope"]\').innerText'))->toContain('Featured only');

    fsiAssertTheFormAskedForItselfOnce($page);

    $page->assertNoAccessibilityIssues();
});

it('adopts a rebuild at once, asking nothing, when the form still holds what the page drew', function () {
    fsiSeedDeferLoading();

    $page = resizeAndSettle(withoutMotion(visit('/oriel-defer-loading')->inLightMode()), 1280, 900)->assertSee('Wire protocol v2');

    $page->script(FSI_PROBE_JS);

    // The positive control for the re-ask above: a form the reader has not
    // moved away from its seed takes the rebuilt node as it is.
    // The settled signal for the negative: the sort's own visit has been answered and applied.
    $page->click('th button:has-text("Budget")')->assertQueryStringHas('sort', 'budget')
        ->assertScript("window.__fsi.some((r) => r.method === 'GET' && r.done === true)", true);
    fsiAwaitSettled($page);

    expect(fsiReevaluations($page))->toBe([])
        ->and($page->script('document.querySelector(\'[data-slot="table-body"] tr td:nth-child(2)\').innerText'))->toBe('Docs sweep');

    $page->assertDontSee('Why featured only?');
});

// ---------------------------------------------------------------------------
// (b) One form's re-evaluation never answers another form's conditions
// ---------------------------------------------------------------------------

it('keeps one form\'s revealed field while another form on the page re-evaluates', function () {
    User::factory()->create(['name' => 'Ada Lovelace']);
    Team::factory()->create(['name' => 'Platform']);
    Task::factory()->create(['project_id' => Project::factory()->create()->id]);

    $page = withoutMotion(visit('/oriel-reactive')->inLightMode())->assertSee('Who a task is assigned to');

    $page->script(FSI_PROBE_JS);

    $page->click('[data-oriel-select="type"]')
        ->click('[role="option"] >> text="Company"');
    $page->assertSee('Company name');
    $page->fill(fsiInput($page, 'Company name'), 'Ada Computing Ltd');
    fsiAwaitSettled($page, 1, '"updated":"type"');

    fsiStartSampling($page, 'Company name');

    // A live change in a DIFFERENT form on the same page.
    $page->click('[data-slot="toggle-buttons"] label:has-text("Person")')
        ->assertScript("document.querySelector('[data-oriel-select=assignable_id]').disabled", false);
    fsiAwaitSettled($page, 1, 'assignable_type');

    $samples = fsiStopSampling($page);

    expect($samples)->not->toBeEmpty()
        ->and(array_values(array_filter($samples, static fn (array $sample): bool => ! $sample['present'] || $sample['value'] !== 'Ada Computing Ltd')))->toBe([]);

    $page->assertSee('VAT number')->assertDontSee('Full name');

    // The assignment form's re-evaluation named that form and asked for that form alone.
    $assign = array_values(array_filter(
        fsiReevaluations($page),
        static fn (array $request): bool => str_contains((string) $request['body'], 'assignable_type'),
    ));

    expect($assign)->not->toBeEmpty()
        ->and($assign[0]['only'])->toBe('formScope')
        ->and(json_decode((string) $assign[0]['body'], true)['_oriel_reactive']['form'])->toBe('/oriel-reactive/assign');
});

// ---------------------------------------------------------------------------
// Several forms round-tripping at once never feed each other
// ---------------------------------------------------------------------------

it('settles in a bounded number of round trips when a rebuild finds several forms diverged', function () {
    User::factory()->create(['name' => 'Ada Lovelace']);
    Team::factory()->create(['name' => 'Platform']);
    Task::factory()->create(['project_id' => Project::factory()->create()->id]);

    $page = withoutMotion(visit('/oriel-reactive')->inLightMode())->assertSee('When a rule outlives its field');
    $page->script(FSI_PROBE_JS);

    // Two forms the reader moves away from their seeds, then a refused submit in a third: its
    // redirect rebuilds the page, and both diverged forms ask for themselves. Each one's post goes
    // to another path, which Inertia before 3.7 answered by cancelling every async request in
    // flight, so two forms re-asking on each other's responses would cancel each other without end.
    // It now cancels only the requests aimed at the page itself, and the page's lane still bounds
    // the round trips.
    $page->fill(fsiInput($page, 'Reference'), 'ORD-7');
    $page->fill(fsiInput($page, 'Description'), 'Consulting');
    $page->click('[data-oriel-select="filer"]')->click('[role="option"] >> text="Individual"');
    fsiAwaitSettled($page, 1, '"updated":"filer"');

    $page->script(FSI_PROBE_JS);
    $page->click('button[type="submit"] >> text=Save filing')
        ->assertScript("window.__fsi.some((r) => r.method === 'POST' && !r.url.includes('/_oriel/reactive') && r.done === true)", true);
    fsiAwaitSettled($page, 1);

    $reactive = fsiReevaluations($page);

    // One scoped round trip per diverged form, sent one at a time.
    expect(count($reactive))->toBeGreaterThanOrEqual(1)
        ->and(count($reactive))->toBeLessThanOrEqual(3)
        ->and($page->script('(() => { const l = Array.from(document.querySelectorAll("label")).find((el) => el.textContent.replace(/\*/g, "").trim() === "Reference"); return document.getElementById(l.htmlFor).value; })()'))->toBe('ORD-7');
});
