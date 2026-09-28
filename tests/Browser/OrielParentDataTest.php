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
        this.__call = { method: method, url: String(url), body: null };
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

it('draws the same prefix the server computes for a title', function () {
    expect(OrielParentDataPage::prefixFor('Quarterly render report'))->toBe('QRR')
        ->and(OrielParentDataPage::prefixFor(null))->toBe('TSK');
});
