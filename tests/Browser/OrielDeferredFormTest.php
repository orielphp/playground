<?php

declare(strict_types=1);

use App\Models\Project;

// A layout deferred inside a page form.
//
// The pre-arrival decision is about which requests the client makes, so the load-bearing
// assertions are made at the request. Above all, the submit that is not sent while the budget
// section is withheld, then the one that is, carrying the budget. The DOM is read for what the
// reader sees in between: the held button, the placeholder's geometry, the notes each condition
// draws, and the error beside the arrived field.
//
// The CSRF-bearing submit cannot be proven by either Pest layer, so it is clicked live on the Yerd
// site.

function seedDeferredFormBrowserDemo(): Project
{
    return Project::factory()->create(['name' => 'Wire protocol v2', 'status' => 'active', 'budget' => 120000]);
}

/**
 * Records every XHR the page sends (method, URL, loaded set, body) and can hold the section's
 * follow-up in the browser (`window.__dfHold = true`, then `window.__dfRelease()`). The follow-up
 * is the form's re-evaluation naming no field, so it is told apart from a live change's by
 * `"updated":null`. A held request the router cancels is never sent and its abort is reported to
 * Inertia by hand, as recordDeferLoadingRequests() does. Patched on the prototype so it survives
 * the client-side navigation from the check page.
 */
const DFF_PROBE_JS = <<<'JS'
    window.__df = [];
    window.__dfHold = false;
    window.__dfHeld = [];
    if (!window.__dfProbe) {
        window.__dfProbe = true;
        const open = XMLHttpRequest.prototype.open;
        const setHeader = XMLHttpRequest.prototype.setRequestHeader;
        const send = XMLHttpRequest.prototype.send;
        const abort = XMLHttpRequest.prototype.abort;
        window.__dfRelease = function () {
            window.__dfHold = false;
            const held = window.__dfHeld;
            window.__dfHeld = [];
            held.forEach(function (entry) {
                if (!entry.xhr.__df.aborted) {
                    entry.xhr.__df.sent = true;
                    send.call(entry.xhr, entry.body);
                }
            });
        };
        XMLHttpRequest.prototype.abort = function () {
            if (this.__df && this.__df.held && !this.__df.sent) {
                this.__df.aborted = true;
                if (typeof this.onabort === 'function') this.onabort();
                return;
            }
            if (this.__df) this.__df.aborted = true;
            return abort.apply(this, arguments);
        };
        XMLHttpRequest.prototype.open = function (method, url) {
            const entry = { method: String(method).toUpperCase(), url: String(url), loaded: null, body: null, held: false, sent: false };
            this.__df = entry;
            // Done a task after the request ends, past the microtasks that apply its answer.
            this.addEventListener('loadend', () => setTimeout(() => { entry.done = true; }));
            return open.apply(this, arguments);
        };
        XMLHttpRequest.prototype.setRequestHeader = function (name, value) {
            if (this.__df && String(name).toLowerCase() === 'x-oriel-loaded') this.__df.loaded = value;
            return setHeader.call(this, name, value);
        };
        XMLHttpRequest.prototype.send = function (body) {
            if (this.__df) {
                this.__df.body = typeof body === 'string' ? body : null;
                window.__df.push(this.__df);
            }
            if (window.__dfHold && this.__df && this.__df.body !== null && this.__df.body.includes('"updated":null')) {
                this.__df.held = true;
                window.__dfHeld.push({ xhr: this, body: body });
                return;
            }
            if (this.__df) this.__df.sent = true;
            return send.call(this, body);
        };
    }
JS;

/**
 * @return list<array{method: string, url: string, loaded: ?string, body: ?string, held: bool, sent: bool}>
 */
function deferredFormRequests(mixed $page): array
{
    return array_map(static fn (mixed $entry): array => (array) $entry, (array) $page->script('window.__df'));
}

/** A reactive post naming `$updated` has been answered and applied, and every request sent since has too. */
function deferredFormAnswered(string $updated): string
{
    return sprintf(
        "window.__df.some((r) => (r.body || '').includes(%s) && r.done === true) && window.__df.every((r) => !r.sent || r.done === true)",
        json_encode('"updated":"'.$updated.'"'),
    );
}

/**
 * @return list<array{method: string, url: string, loaded: ?string, body: ?string, held: bool, sent: bool}>
 */
function deferredFormSubmits(mixed $page): array
{
    return array_values(array_filter(
        deferredFormRequests($page),
        static fn (array $request): bool => $request['method'] === 'PUT' && str_ends_with(parse_url($request['url'], PHP_URL_PATH) ?: '', '/oriel-form-deferral'),
    ));
}

/**
 * @return list<array{method: string, url: string, loaded: ?string, body: ?string, held: bool, sent: bool}>
 */
function deferredFormFollowUps(mixed $page): array
{
    return array_values(array_filter(
        deferredFormRequests($page),
        static fn (array $request): bool => $request['method'] === 'POST' && str_contains($request['url'], '/_oriel/reactive') && str_contains((string) $request['body'], '"updated":null'),
    ));
}

/** Opens the demo from the check page, so the probe is in place before its first request. */
function openDeferredFormDemo(bool $hold, int $height = 900): mixed
{
    $page = withoutMotion(visit('/oriel-check')->resize(1280, $height))->assertSee('Oriel link check');

    $page->script(DFF_PROBE_JS);

    if ($hold) {
        $page->script('window.__dfHold = true');
    }

    $page->click('[aria-label="Demo pages"] >> text=Section deferral')->assertPathIs('/oriel-form-deferral');
    $page->assertSee('Project name');

    return $page;
}

/** The input a label names, as an explicit selector: Oriel's inputs are keyed by `useId()`, not by name. */
function deferredFormInput(mixed $page, string $label): string
{
    $id = $page->script('(() => { const l = Array.from(document.querySelectorAll("label")).find((el) => el.textContent.replace(/\*/g, "").trim() === '.json_encode($label).'); return l ? l.htmlFor : null; })()');

    return '[id="'.$id.'"]';
}

// The section's arrival: the placeholder leaves in the render that draws the field, so the count
// reaching 0 is the property to wait on. A visible heading is not, since the placeholder carries the
// section's own chrome.
const DFF_WITHHELD_COUNT_JS = 'document.querySelectorAll("[data-oriel-withheld]").length';

const DFF_SUBMIT_DISABLED_JS = 'document.querySelector(\'form button[type="submit"]\').disabled';

// ---------------------------------------------------------------------------
// The pre-arrival submit: held, the section asked for, then sent whole
// ---------------------------------------------------------------------------

it('holds a submit pressed before the budget section arrives, and sends it carrying the budget once it does', function () {
    $project = seedDeferredFormBrowserDemo();

    $page = openDeferredFormDemo(hold: true);

    expect($page->script('document.querySelectorAll("[data-oriel-withheld]").length'))->toBe(1);

    $page->fill(deferredFormInput($page, 'Project name'), 'Wire protocol v3');
    $page->click('button[type="submit"] >> text=Save project');

    // The suppression: no submit leaves while the section is withheld.
    expect(deferredFormSubmits($page))->toBe([])
        ->and($page->script(DFF_SUBMIT_DISABLED_JS))->toBeTrue()
        // The follow-up the hold waits on is the form's re-evaluation, naming
        // the section and carrying the reader's entries.
        ->and(deferredFormFollowUps($page))->not->toBeEmpty();

    $followUp = deferredFormFollowUps($page)[0];

    // Sent as the section came into view on the first paint, so it carries the
    // state the form held then, before the edit; the submit carries the edit.
    expect($followUp['held'])->toBeTrue()
        ->and($followUp['loaded'])->toBe('project-budget')
        ->and(json_decode((string) $followUp['body'], true)['_oriel_reactive']['state'])->toMatchArray(['name' => 'Wire protocol v2', 'status' => 'active']);

    $page->script('window.__dfRelease()');
    $page->assertSee('Project saved');

    // The positive control of the suppression above: exactly one submit, and it
    // carries the field that arrived after it was pressed.
    $submits = deferredFormSubmits($page);

    expect($submits)->toHaveCount(1)
        ->and(json_decode((string) $submits[0]['body'], true))->toMatchArray(['name' => 'Wire protocol v3', 'status' => 'active', 'budget' => 120000])
        ->and($project->fresh()->name)->toBe('Wire protocol v3')
        ->and($project->fresh()->budget)->toEqual(120000);
});

it('sends a submit pressed after the section arrived at once', function () {
    $project = seedDeferredFormBrowserDemo();

    $page = openDeferredFormDemo(hold: false);
    $page->assertScript(DFF_WITHHELD_COUNT_JS, 0);

    $page->fill(deferredFormInput($page, 'Budget'), '98000');
    $page->click('button[type="submit"] >> text=Save project');
    $page->assertSee('Project saved');

    expect(deferredFormSubmits($page))->toHaveCount(1)
        ->and(json_decode((string) deferredFormSubmits($page)[0]['body'], true)['budget'])->toBe('98000')
        ->and($project->fresh()->budget)->toEqual(98000);
});

it('draws the server\'s refusal beside the arrived budget field, and passes accessibility on it', function () {
    seedDeferredFormBrowserDemo();

    $page = openDeferredFormDemo(hold: false);
    $page->assertScript(DFF_WITHHELD_COUNT_JS, 0);
    $page->fill(deferredFormInput($page, 'Budget'), '');
    $page->click('button[type="submit"] >> text=Save project');
    $page->assertSee('The budget field is required.');

    // The redirect after the 422 is a full response, and it withholds the section. The section
    // arrives in the form's own answer, which never touches the page's envelope, so this
    // redirect's envelope is deep-equal to the first paint's and Inertia keeps the old object: the
    // form sees no rebuild, keeps the section its follow-up answered, and does not fetch it a
    // second time.
    // What the reader sees is the message beside the field they cleared, still cleared, never the
    // form's notice for errors nothing on the page can draw.
    $budget = deferredFormInput($page, 'Budget');

    expect($page->script('document.querySelector(\''.$budget.'\').getAttribute("aria-invalid")'))->toBe('true')
        ->and($page->script('document.querySelector(\''.$budget.'\').value'))->toBe('')
        ->and($page->script('document.querySelectorAll(\'[data-slot="oriel-form-orphan-errors"]\').length'))->toBe(0)
        ->and(count(deferredFormFollowUps($page)))->toBe(1);

    $page->assertNoAccessibilityIssues();
});

// ---------------------------------------------------------------------------
// The placeholder: geometry and accessibility while the section is withheld
// ---------------------------------------------------------------------------

it('paints the section\'s own chrome and a skeleton inside it while withheld, above the submit', function () {
    seedDeferredFormBrowserDemo();

    $page = openDeferredFormDemo(hold: true);

    $box = $page->script(<<<'JS'
        (() => {
            const skeleton = document.querySelector('[data-oriel-withheld]');
            const section = skeleton.closest('[data-slot="card"]');
            const description = Array.from(section.querySelectorAll('*')).find((el) => el.children.length === 0 && el.textContent.trim() === 'Loaded when this section scrolls into view.');
            const submit = document.querySelector('form button[type="submit"]');
            const r = (el) => el.getBoundingClientRect();
            return {
                role: skeleton.getAttribute('role') ?? skeleton.querySelector('[role="status"]')?.getAttribute('role') ?? null,
                busy: skeleton.getAttribute('aria-busy') ?? skeleton.querySelector('[aria-busy]')?.getAttribute('aria-busy') ?? null,
                skeletonTop: r(skeleton).top, skeletonBottom: r(skeleton).bottom, skeletonHeight: r(skeleton).height,
                skeletonLeft: r(skeleton).left, skeletonRight: r(skeleton).right,
                descriptionBottom: r(description).bottom,
                sectionLeft: r(section).left, sectionRight: r(section).right, sectionBottom: r(section).bottom,
                submitTop: r(submit).top,
            };
        })()
    JS);

    expect($box['role'])->toBe('status')
        ->and($box['busy'])->toBe('true')
        // Inside the card, under its own heading and description, with room.
        ->and($box['skeletonTop'])->toBeGreaterThanOrEqual($box['descriptionBottom'])
        ->and($box['skeletonHeight'])->toBeGreaterThan(40)
        ->and($box['skeletonLeft'])->toBeGreaterThan($box['sectionLeft'])
        ->and($box['skeletonRight'])->toBeLessThan($box['sectionRight'])
        ->and($box['skeletonBottom'])->toBeLessThanOrEqual($box['sectionBottom'])
        // The form's submit row still sits below the section.
        ->and($box['submitTop'])->toBeGreaterThan($box['sectionBottom']);

    $page->assertNoAccessibilityIssues();

    // Still withheld after the scan, so the scan saw the placeholder.
    expect($page->script('document.querySelectorAll("[data-oriel-withheld]").length'))->toBe(1);

    $page->script('window.__dfRelease()');
    $page->assertSee('Budget');
    $page->assertNoAccessibilityIssues();
});

// ---------------------------------------------------------------------------
// Conditions while the section is withheld, and on arrival
// ---------------------------------------------------------------------------

it('keeps a condition that reads the withheld budget answering from the record\'s value', function () {
    // A short viewport keeps the section below the fold, so nothing has asked
    // for it when the status changes.
    seedDeferredFormBrowserDemo();

    $page = openDeferredFormDemo(hold: false, height: 420);
    $page->assertSee('Budgets above 100,000 need a second approver.');

    $page->click('[data-oriel-select="status"]')->click('[role="option"] >> text="Planned"')
        ->assertScript(deferredFormAnswered('status'), true);

    // The observed property is the note the reader sees.
    expect($page->script('document.querySelectorAll("[data-oriel-withheld]").length'))->toBe(1)
        ->and(collect(deferredFormRequests($page))->filter(fn (array $r): bool => str_contains((string) $r['body'], '"updated":"status"'))->count())->toBe(1);

    $page->assertSee('Budgets above 100,000 need a second approver.');
});

it('builds the arriving section against the status the reader chose', function () {
    seedDeferredFormBrowserDemo();

    $page = openDeferredFormDemo(hold: false, height: 420);

    // The settled signal for the negative: the status's own round trip has been answered.
    $page->click('[data-oriel-select="status"]')->click('[role="option"] >> text="Done"')
        ->assertScript(deferredFormAnswered('status'), true);
    $page->assertDontSee('A finished project keeps its budget for the record.');

    $page->script('document.querySelector("[data-oriel-withheld]").scrollIntoView()');
    $page->assertSee('A finished project keeps its budget for the record.');

    $followUp = deferredFormFollowUps($page)[0];

    expect(json_decode((string) $followUp['body'], true)['_oriel_reactive']['state']['status'])->toBe('done');
});
