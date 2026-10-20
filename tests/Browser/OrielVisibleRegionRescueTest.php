<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\WorkspaceSetting;

// A visible-triggered region that throws is contained as a load-triggered one is: the server
// rescues its prop and names it in rescuedProps, and the renderer draws the region's error with a
// retry where WhenVisible, which has no rescue slot, would otherwise draw nothing.
//
// Seeds nothing: the workspace region reads the lowest workspace row with firstOrFail(), so with
// no row it throws. The projects region beside it is the positive control that a healthy visible
// region on the same page loads.

/**
 * Records every Inertia partial-reload header from the moment it is installed. Its own name and
 * window key, since Pest loads browser test files independently. Idempotent, because re-wrapping
 * an already wrapped setter recurses.
 */
function recordVisibleRegionPartials(): string
{
    return <<<'JS'
        window.__orielVisibleRegions = [];
        if (!window.__orielVisibleRegionsProbe) {
            window.__orielVisibleRegionsProbe = XMLHttpRequest.prototype.setRequestHeader;
            XMLHttpRequest.prototype.setRequestHeader = function (name, value) {
                if (String(name).toLowerCase() === 'x-inertia-partial-data') {
                    window.__orielVisibleRegions.push(value);
                }
                return window.__orielVisibleRegionsProbe.call(this, name, value);
            };
        }
    JS;
}

it('paints a contained, announced, retryable error when a visible-deferred region throws, beside a healthy one that loads', function (string $mode) {
    $page = withoutMotion(visit('/oriel-visible-regions')->{$mode}())->assertSee('Visible regions');

    $page->assertSee('This section could not be loaded.')
        ->assertSee('Projects: 0');

    expect($page->script('document.querySelectorAll(\'[data-slot="region-error"]\').length'))->toBe(1)
        ->and($page->script('document.querySelector(\'[data-slot="region-error"]\').getAttribute("role")'))->toBe('alert')
        ->and($page->script('document.querySelectorAll(\'[data-slot="region-retry"]\').length'))->toBe(1)
        // The error stands in the failed region's own section, not the healthy one's.
        ->and($page->script('document.querySelector(\'[data-slot="region-error"]\').closest(\'[data-slot="card"]\').innerText.split("\\n")[0]'))->toBe('Workspace');

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
})->with(['inLightMode', 'inDarkMode']);

it('retries only the failed visible region, and resolves it in place once the cause is gone', function () {
    $page = withoutMotion(visit('/oriel-visible-regions')->inLightMode())
        ->assertSee('This section could not be loaded.')
        ->assertSee('Projects: 0');

    // Installed once both regions have settled, so it sees the retry's request alone.
    $page->script(recordVisibleRegionPartials());

    $url = $page->script('window.location.href');

    $owner = User::factory()->create(['name' => 'Olive Owner', 'email' => 'owner@example.com']);

    WorkspaceSetting::create([
        'owner_id' => $owner->id,
        'name' => 'Design workspace',
        'notifications_enabled' => false,
        'visibility' => 'private',
        'seat_limit' => 10,
    ]);

    $page->click('[data-slot="region-retry"]');

    $page->assertSee('Design workspace');

    expect($page->script('window.__orielVisibleRegions'))->toBe(['regions.workspace'])
        ->and($page->script('document.querySelectorAll(\'[data-slot="region-error"]\').length'))->toBe(0)
        ->and($page->script('window.location.href'))->toBe($url);

    $page->assertSee('Projects: 0');
});
