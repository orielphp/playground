<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Task;
use App\Pages\OrielParentDataPage;
use Oriel\Oriel\Actions\MountedAction;
use Oriel\Oriel\Page;

/**
 * ADR-0113 on /oriel-parent-data: actions nested inside a modal read what the reader typed there.
 *
 * Carrying the parent's state is something the client does, so every request is read back off the
 * wire, not only the page it produced. Both Pest layers run inside Laravel's CSRF exemption, so the
 * accepted requests are also driven live against the .test site (rule 6), recorded in the ADR.
 */
const PARENT_DATA_PROBE_JS = <<<'JS'
(function () {
    if (window.__parentProbe) { return; }
    window.__parentProbe = true;
    window.__parentCalls = [];

    var open = XMLHttpRequest.prototype.open;
    var send = XMLHttpRequest.prototype.send;

    XMLHttpRequest.prototype.open = function (method, url) {
        var call = { method: method, url: String(url), body: null };
        this.__call = call;
        // Done a task after the request ends, past the microtasks that apply its answer.
        this.addEventListener('loadend', function () { setTimeout(function () { call.done = true; }); });
        return open.apply(this, arguments);
    };
    XMLHttpRequest.prototype.send = function (body) {
        if (this.__call) {
            this.__call.body = typeof body === 'string' ? body : null;
            window.__parentCalls.push(this.__call);
        }
        return send.apply(this, arguments);
    };
})();
JS;

const PARENT_DIALOG = '[role="dialog"]:has-text("added to the Renderer audit project")';
const NESTED_DIALOG = '[role="dialog"]:has-text("The prefix starts from")';

/**
 * The body of the last request whose url ends as given.
 *
 * @return array<string, mixed>
 */
function parentDataBody(mixed $page, string $suffix): array
{
    $calls = collect((array) ($page->script('window.__parentCalls') ?? []))
        ->filter(fn (array $call): bool => str_ends_with($call['url'], $suffix));

    expect($calls)->not->toBeEmpty();

    return (array) json_decode((string) $calls->last()['body'], true);
}

function openPlanModal(mixed $page): mixed
{
    $page->script(PARENT_DATA_PROBE_JS);

    return $page->click('button:has-text("Plan a task")')
        ->assertVisible(PARENT_DIALOG);
}

beforeEach(function (): void {
    Project::factory()->create(['name' => 'Renderer audit', 'status' => 'planned', 'budget' => 64500, 'is_featured' => false]);
});

it('opens the nested modal with a prefix read from the parent, and fills the code back in', function () {
    $page = openPlanModal(withoutMotion(visit('/oriel-parent-data')->inLightMode()));

    $page->type(PARENT_DIALOG.' input >> nth=0', 'Quarterly render report')
        ->click(PARENT_DIALOG.' button:has-text("Suggest a code")')
        ->assertVisible(NESTED_DIALOG);

    // The scope path: the nested modal re-evaluated as it opened, carrying the chain, and its
    // prefix was drawn from the parent's title.
    $page->assertValue(NESTED_DIALOG.' input', 'QRR');

    // Opening the nested modal did not also submit the parent form around its button.
    expect(collect((array) $page->script('window.__parentCalls'))->pluck('url')->filter(fn (string $url): bool => str_ends_with($url, '/oriel-parent-data/plan')))->toBeEmpty();

    expect(parentDataBody($page, '/oriel-parent-data/'.Page::REACTIVE_SEGMENT)[Page::REACTIVE_KEY])->toMatchArray([
        Page::REACTIVE_ACTION_KEY => 'suggest-code',
        Page::REACTIVE_PARENTS_KEY => [['key' => 'plan-task', 'state' => ['title' => 'Quarterly render report', 'code' => '']]],
    ]);

    // The request path: the nested submit carries the chain, and the answer's effect fills the
    // parent's code while the parent stays open.
    $page->click(NESTED_DIALOG.' button[type="submit"]')
        ->assertMissing(NESTED_DIALOG)
        ->assertVisible(PARENT_DIALOG)
        ->assertValue(PARENT_DIALOG.' input >> nth=1', 'QRR-'.str_pad((string) (crc32('Quarterly render report') % 1000), 3, '0', STR_PAD_LEFT))
        ->assertNoJavaScriptErrors();

    expect(parentDataBody($page, '/oriel-parent-data/code'))->toMatchArray([
        'prefix' => 'QRR',
        MountedAction::REQUEST_KEY => [['key' => 'plan-task', 'state' => ['title' => 'Quarterly render report', 'code' => '']]],
    ]);
});

it('reports an invalid parent on the parent\'s own field, and writes nothing', function () {
    $page = openPlanModal(withoutMotion(visit('/oriel-parent-data')->inLightMode()));

    $page->click(PARENT_DIALOG.' button:has-text("Save as draft")')
        ->assertSeeIn(PARENT_DIALOG, 'The title field is required.')
        ->assertVisible(PARENT_DIALOG)
        ->assertNoJavaScriptErrors();

    // The failure is painted on the parent's own title field, and the footer click did not also
    // submit the parent form (a pre-existing defect this record fixed).
    $errors = (array) $page->script('[...[...document.querySelectorAll(\'[role="dialog"]\')].find((dialog) => dialog.textContent.includes("added to the Renderer audit project")).querySelectorAll(\'[data-slot="field-error"]\')].map((node) => node.textContent.trim())');

    expect($errors)->toHaveCount(1)
        ->and($errors[0])->toBe('The title field is required.')
        ->and(Task::query()->where('title', 'like', 'Draft:%')->count())->toBe(0)
        ->and(collect((array) $page->script('window.__parentCalls'))->pluck('url')->filter(fn (string $url): bool => str_ends_with($url, '/oriel-parent-data/plan')))->toBeEmpty();
});

// Pre-existing (ADR-0102), found live: a modal's re-evaluation answer was read on success, and
// after a failed visit Inertia reports the page's kept errors instead, so every answer was dropped.
it('still answers the nested modal after a failed visit left errors on the page', function () {
    $page = openPlanModal(withoutMotion(visit('/oriel-parent-data')->inLightMode()));

    $page->click(PARENT_DIALOG.' button:has-text("Save as draft")')
        ->assertSeeIn(PARENT_DIALOG, 'The title field is required.')
        ->type(PARENT_DIALOG.' input >> nth=0', 'Quarterly render report')
        ->click(PARENT_DIALOG.' button:has-text("Suggest a code")')
        ->assertVisible(NESTED_DIALOG)
        ->assertValue(NESTED_DIALOG.' input', 'QRR')
        ->assertNoJavaScriptErrors();
});

it('saves a draft from the parent\'s validated title', function () {
    $page = openPlanModal(withoutMotion(visit('/oriel-parent-data')->inLightMode()));

    $page->type(PARENT_DIALOG.' input >> nth=0', 'Audit fonts')
        ->click(PARENT_DIALOG.' button:has-text("Save as draft")')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('Draft saved')
        ->assertVisible(PARENT_DIALOG)
        ->assertNoJavaScriptErrors();

    expect(parentDataBody($page, '/oriel-parent-data/draft'))->toBe([
        MountedAction::REQUEST_KEY => [['key' => 'plan-task', 'state' => ['title' => 'Audit fonts', 'code' => '']]],
    ])->and(Task::query()->where('title', 'Draft: Audit fonts')->count())->toBe(1);
});

it('passes axe with the parent and the nested modal open, in both modes', function (string $mode) {
    $page = withoutMotion($mode === 'dark' ? visit('/oriel-parent-data')->inDarkMode() : visit('/oriel-parent-data')->inLightMode());

    openPlanModal($page)->assertNoAccessibilityIssues();

    $page->type(PARENT_DIALOG.' input >> nth=0', 'Audit fonts')
        ->click(PARENT_DIALOG.' button:has-text("Suggest a code")')
        ->assertVisible(NESTED_DIALOG)
        ->assertValue(NESTED_DIALOG.' input', 'AF')
        ->assertNoAccessibilityIssues();
})->with(['light', 'dark']);

/*
 * ADR-0114: "Request a review" validates the parent in mountUsing(), on a mount pass its click sends
 * before any modal. The maintainer elected v5's exact feel: no modal until the check answers. That
 * is a window, so it is sampled every 40ms across a round trip SlowSubmits holds open, and the
 * samples prove they were taken while the trigger was busy.
 */
const REVIEW_DIALOG = '[role="dialog"]:has-text("A reviewer is asked")';

const REVIEW_SAMPLER_JS = <<<'JS'
(function () {
    window.__reviewSamples = [];
    var trigger = [...document.querySelectorAll('button')].find(function (b) { return b.textContent.trim() === 'Request a review'; });
    window.__reviewTimer = setInterval(function () {
        var dialog = [...document.querySelectorAll('[role="dialog"]')].find(function (d) { return d.textContent.includes('A reviewer is asked'); });
        var subject = dialog ? [...dialog.querySelectorAll('label')].find(function (l) { return l.textContent.trim().startsWith('Subject'); }) : null;
        var input = subject ? document.getElementById(subject.htmlFor) : null;
        var parent = [...document.querySelectorAll('[role="dialog"]')].some(function (d) { return d.textContent.includes('added to the Renderer audit project'); });
        window.__reviewSamples.push({ busy: trigger ? trigger.disabled : null, open: Boolean(dialog), subject: input ? input.value : null, parent: parent });
    }, 40);
})();
JS;

/** @return list<array{busy: ?bool, open: bool, subject: ?string, parent: bool}> */
function reviewSamples(mixed $page): array
{
    $page->script('clearInterval(window.__reviewTimer)');

    return array_values((array) $page->script('window.__reviewSamples'));
}

it('opens no review modal while the parent is invalid, and paints the parent\'s own title', function () {
    $page = openPlanModal(withoutMotion(visit('/oriel-parent-data?slow=1200')->inLightMode()));

    $page->script(REVIEW_SAMPLER_JS);
    $page->click(PARENT_DIALOG.' button:has-text("Request a review")')
        ->assertSeeIn(PARENT_DIALOG, 'The title field is required.')
        ->assertMissing(REVIEW_DIALOG)
        ->assertNoJavaScriptErrors();

    $samples = reviewSamples($page);

    expect(collect($samples)->where('busy', true))->not->toBeEmpty()
        ->and(collect($samples)->where('open', true))->toBeEmpty();

    $errors = (array) $page->script('[...[...document.querySelectorAll(\'[role="dialog"]\')].find((dialog) => dialog.textContent.includes("added to the Renderer audit project")).querySelectorAll(\'[data-slot="field-error"]\')].map((node) => node.textContent.trim())');

    expect($errors)->toBe(['The title field is required.']);

    // The mount pass is the request the client makes, so it is read back off the wire. It rides
    // the page's query string, `?slow=` included.
    $mount = collect((array) $page->script('window.__parentCalls'))->filter(fn (array $call): bool => str_contains($call['url'], '/oriel-parent-data/'.Page::REACTIVE_SEGMENT));

    expect($mount)->toHaveCount(1)
        ->and(json_decode((string) $mount->first()['body'], true)[Page::REACTIVE_KEY])->toMatchArray([
            Page::REACTIVE_ACTION_KEY => 'request-review',
            Page::REACTIVE_MOUNTING_KEY => true,
            Page::REACTIVE_OPENING_KEY => ['reviewer', 'subject'],
            Page::REACTIVE_PARENTS_KEY => [['key' => 'plan-task', 'state' => ['title' => '', 'code' => '']]],
        ])->and(collect((array) $page->script('window.__parentCalls'))->pluck('url')->filter(fn (string $url): bool => str_contains($url, '/oriel-parent-data/review') || str_contains($url, '/oriel-parent-data/plan')))->toBeEmpty();
});

it('opens the review modal only once the page mounted it, its subject right at first paint', function () {
    $page = openPlanModal(withoutMotion(visit('/oriel-parent-data?slow=1200')->inLightMode()));

    $page->type(PARENT_DIALOG.' input >> nth=0', 'Quarterly render report');
    $page->script(REVIEW_SAMPLER_JS);
    $page->click(PARENT_DIALOG.' button:has-text("Request a review")')
        ->assertVisible(REVIEW_DIALOG)
        ->assertValue(REVIEW_DIALOG.' input >> nth=1', 'Review: Quarterly render report')
        ->assertNoJavaScriptErrors();

    // The click returns as the answer paints, inside one 40ms tick, so the recording is read only
    // once it holds a sample of the open modal.
    $page->script('new Promise((resolve) => { const started = performance.now(); (function poll() { if (window.__reviewSamples.some((sample) => sample.open) || performance.now() - started > 2000) { resolve(); return; } setTimeout(poll, 20); })(); })');

    $samples = collect(reviewSamples($page));
    $firstOpen = $samples->firstWhere('open', true);

    // No modal while the trigger was busy, and none before the answer: v5's exact feel.
    expect($samples->where('busy', true))->not->toBeEmpty()
        ->and($samples->where('busy', true)->where('open', true))->toBeEmpty()
        ->and($firstOpen)->not->toBeNull()
        ->and($firstOpen['subject'] ?? null)->toBe('Review: Quarterly render report');

    // One mount pass, and the opened form sent no open pass of its own.
    expect(collect((array) $page->script('window.__parentCalls'))->pluck('url')->filter(fn (string $url): bool => str_contains($url, '/oriel-parent-data/'.Page::REACTIVE_SEGMENT)))->toHaveCount(1);

    $page->type(REVIEW_DIALOG.' input >> nth=0', 'Ada')
        ->click(REVIEW_DIALOG.' button[type="submit"]')
        ->assertMissing(REVIEW_DIALOG)
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('Ada was asked to review "Quarterly render report".')
        ->assertVisible(PARENT_DIALOG)
        ->assertNoJavaScriptErrors();

    expect(parentDataBody($page, '/oriel-parent-data/review'))->toMatchArray([
        'reviewer' => 'Ada',
        'subject' => 'Review: Quarterly render report',
        MountedAction::REQUEST_KEY => [['key' => 'plan-task', 'state' => ['title' => 'Quarterly render report', 'code' => '']]],
    ]);
});

// Review round one, F1: the answer opened the review modal alone over nothing, and its submit
// posted the dismissed parent's state.
it('opens no review modal when the reader dismisses the parent while the check is in flight', function () {
    $page = openPlanModal(withoutMotion(visit('/oriel-parent-data?slow=1200')->inLightMode()));

    $page->type(PARENT_DIALOG.' input >> nth=0', 'Quarterly render report');
    $page->script(REVIEW_SAMPLER_JS);

    // Clicked and dismissed from inside the page, 300ms apart: a second driver call could wait for
    // the in-flight request first, and the dismissal has to land while the trigger is busy, which
    // the samples below prove.
    $page->script(<<<'JS'
        (function () {
            var parent = [...document.querySelectorAll('[role="dialog"]')].find(function (d) { return d.textContent.includes('added to the Renderer audit project'); });
            [...parent.querySelectorAll('button')].find(function (b) { return b.textContent.trim() === 'Request a review'; }).click();
            setTimeout(function () { parent.querySelector('button[aria-label="Close"]').click(); }, 300);
        })();
        JS);
    $page->assertMissing(PARENT_DIALOG);

    // The settled signal for the negatives below: the check's answer has landed and been applied,
    // and the sampler has run once since.
    $page->assertScript('window.__parentCalls.some((call) => call.url.includes('.json_encode('/oriel-parent-data/'.Page::REACTIVE_SEGMENT).') && call.done === true)', true);
    $page->assertScript('window.__reviewSamples.length > '.(int) $page->script('window.__reviewSamples.length'), true);

    $samples = collect(reviewSamples($page));

    expect($samples->where('busy', true)->where('parent', false))->not->toBeEmpty()
        ->and($samples->where('open', true))->toBeEmpty()
        ->and(collect((array) $page->script('window.__parentCalls'))->pluck('url')->filter(fn (string $url): bool => str_contains($url, '/oriel-parent-data/'.Page::REACTIVE_SEGMENT)))->toHaveCount(1);

    $page->assertMissing(REVIEW_DIALOG)->assertNoJavaScriptErrors();
});

it('clears the parent\'s painted error once a later mount returns, as v5 resets its bag', function () {
    $page = openPlanModal(withoutMotion(visit('/oriel-parent-data')->inLightMode()));

    $page->click(PARENT_DIALOG.' button:has-text("Request a review")')
        ->assertSeeIn(PARENT_DIALOG, 'The title field is required.')
        ->type(PARENT_DIALOG.' input >> nth=0', 'Audit fonts')
        ->click(PARENT_DIALOG.' button:has-text("Request a review")')
        ->assertVisible(REVIEW_DIALOG)
        ->assertDontSeeIn(PARENT_DIALOG, 'The title field is required.')
        ->assertNoJavaScriptErrors();
});

it('passes axe with the review modal open over its parent, in both modes', function (string $mode) {
    $page = withoutMotion($mode === 'dark' ? visit('/oriel-parent-data')->inDarkMode() : visit('/oriel-parent-data')->inLightMode());

    openPlanModal($page)
        ->type(PARENT_DIALOG.' input >> nth=0', 'Audit fonts')
        ->click(PARENT_DIALOG.' button:has-text("Request a review")')
        ->assertVisible(REVIEW_DIALOG)
        ->assertValue(REVIEW_DIALOG.' input >> nth=1', 'Review: Audit fonts')
        ->assertNoAccessibilityIssues();
})->with(['light', 'dark']);

/*
 * ADR-0114 amendment on the same page: "Share the plan" is a confirmation, a modal with no form,
 * and it checks the plan's title the same way before it asks.
 */
const SHARE_DIALOG = '[role="alertdialog"]:has-text("Share this plan?")';

const SHARE_SAMPLER_JS = <<<'JS'
(function () {
    window.__shareSamples = [];
    var trigger = [...document.querySelectorAll('button')].find(function (b) { return b.textContent.trim() === 'Share the plan'; });
    window.__shareTimer = setInterval(function () {
        var dialog = [...document.querySelectorAll('[role="alertdialog"]')].some(function (d) { return d.textContent.includes('Share this plan?'); });
        window.__shareSamples.push({ busy: trigger ? trigger.disabled : null, open: dialog });
    }, 40);
})();
JS;

/** @return list<array{busy: ?bool, open: bool}> */
function shareSamples(mixed $page, bool $awaitOpen = false): array
{
    if ($awaitOpen) {
        $page->script('new Promise((resolve) => { const started = performance.now(); (function poll() { if (window.__shareSamples.some((sample) => sample.open) || performance.now() - started > 2000) { resolve(); return; } setTimeout(poll, 20); })(); })');
    }

    $page->script('clearInterval(window.__shareTimer)');

    return array_values((array) $page->script('window.__shareSamples'));
}

it('asks for no confirmation while the parent is invalid, and paints the parent\'s own title', function () {
    $page = openPlanModal(withoutMotion(visit('/oriel-parent-data?slow=1200')->inLightMode()));

    $page->script(SHARE_SAMPLER_JS);
    $page->click(PARENT_DIALOG.' button:has-text("Share the plan")')
        ->assertSeeIn(PARENT_DIALOG, 'The title field is required.')
        ->assertMissing(SHARE_DIALOG)
        ->assertNoJavaScriptErrors();

    $samples = collect(shareSamples($page));

    expect($samples->where('busy', true))->not->toBeEmpty()
        ->and($samples->where('open', true))->toBeEmpty();

    // The mount pass is the request the client makes: no form, so nothing seeded and nothing opening.
    $mount = collect((array) $page->script('window.__parentCalls'))->filter(fn (array $call): bool => str_contains($call['url'], '/oriel-parent-data/'.Page::REACTIVE_SEGMENT));

    expect($mount)->toHaveCount(1)
        ->and(json_decode((string) $mount->first()['body'], true)[Page::REACTIVE_KEY])->toMatchArray([
            Page::REACTIVE_ACTION_KEY => 'share-plan',
            Page::REACTIVE_MOUNTING_KEY => true,
            Page::REACTIVE_OPENING_KEY => [],
            Page::REACTIVE_PARENTS_KEY => [['key' => 'plan-task', 'state' => ['title' => '', 'code' => '']]],
        ])->and(collect((array) $page->script('window.__parentCalls'))->pluck('url')->filter(fn (string $url): bool => str_contains($url, '/oriel-parent-data/share')))->toBeEmpty();
});

it('asks for the confirmation only once the page mounted it, and the confirmed share carries the parent', function () {
    $page = openPlanModal(withoutMotion(visit('/oriel-parent-data?slow=1200')->inLightMode()));

    $page->type(PARENT_DIALOG.' input >> nth=0', 'Quarterly render report');
    $page->script(SHARE_SAMPLER_JS);
    $page->click(PARENT_DIALOG.' button:has-text("Share the plan")')
        ->assertVisible(SHARE_DIALOG)
        ->assertNoJavaScriptErrors();

    $samples = collect(shareSamples($page, awaitOpen: true));

    // No confirmation while the trigger was busy, and one once the answer landed.
    expect($samples->where('busy', true))->not->toBeEmpty()
        ->and($samples->where('busy', true)->where('open', true))->toBeEmpty()
        ->and($samples->where('open', true))->not->toBeEmpty();

    $page->click(SHARE_DIALOG.' button:has-text("Share")')
        ->assertMissing(SHARE_DIALOG)
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('The team was told about "Quarterly render report".')
        ->assertVisible(PARENT_DIALOG)
        ->assertNoJavaScriptErrors();

    expect(parentDataBody($page, '/oriel-parent-data/share'))->toMatchArray([
        MountedAction::REQUEST_KEY => [['key' => 'plan-task', 'state' => ['title' => 'Quarterly render report', 'code' => '']]],
    ]);

    // Review round two of the ADR-0114 amendment, R2-5, pre-existing: the trigger is disabled while
    // the confirmed visit is in flight, so focus fell to the page body and stayed there; it returns
    // to the trigger once the visit frees it. Read bounded, since that is after the visit lands.
    expect($page->script('new Promise((resolve) => { const started = performance.now(); (function poll() { const trigger = [...document.querySelectorAll(\'button\')].find((b) => b.textContent.trim() === "Share the plan"); if (trigger !== undefined && document.activeElement === trigger) { resolve(true); return; } if (performance.now() - started > 3000) { resolve(false); return; } setTimeout(poll, 20); })(); })'))->toBeTrue();
});

it('passes axe with the confirmation open over its parent, in both modes', function (string $mode) {
    $page = withoutMotion($mode === 'dark' ? visit('/oriel-parent-data')->inDarkMode() : visit('/oriel-parent-data')->inLightMode());

    openPlanModal($page)
        ->type(PARENT_DIALOG.' input >> nth=0', 'Audit fonts')
        ->click(PARENT_DIALOG.' button:has-text("Share the plan")')
        ->assertVisible(SHARE_DIALOG)
        ->assertNoAccessibilityIssues();
})->with(['light', 'dark']);

it('draws the same prefix the server computes for a title', function () {
    expect(OrielParentDataPage::prefixFor('Quarterly render report'))->toBe('QRR')
        ->and(OrielParentDataPage::prefixFor(null))->toBe('TSK');
});
