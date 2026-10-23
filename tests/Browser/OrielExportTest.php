<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Oriel\Oriel\Exports\Models\Export;

/**
 * The projects list's export, v5's modal and its queued files, run synchronously by the testing
 * queue. The submit is something the client does, so the url it posts to (carrying the reader's
 * search) is asserted, not only the notification that comes back. The export and download routes
 * are CSRF-bearing and neither Pest layer can see that, so they are also clicked live.
 */
const EXPORT_PROBE_JS = <<<'JS'
(function () {
    if (window.__exportProbe) { return; }
    window.__exportProbe = true;
    window.__exportCalls = [];

    var open = XMLHttpRequest.prototype.open;

    XMLHttpRequest.prototype.open = function (method, url) {
        window.__exportCalls.push({ method: method, url: String(url) });
        return open.apply(this, arguments);
    };
    var fetchOriginal = window.fetch;
    window.fetch = function (input, init) {
        window.__exportCalls.push({ method: 'FETCH ' + ((init && init.method) || 'GET'), url: String(input && input.url ? input.url : input) });
        return fetchOriginal.apply(this, arguments);
    };
    document.addEventListener('submit', function (event) {
        window.__exportCalls.push({ method: 'SUBMIT prevented=' + event.defaultPrevented, url: String(event.target.action) });
    }, true);
})();
JS;

/** Clicks the control a (possibly visually hidden) label names. */
function exportControl(string $label): string
{
    return sprintf(<<<'JS'
        (() => {
            const label = [...document.querySelectorAll('[data-slot="dialog-content"] label')].find((element) => element.textContent.trim() === %s);
            const control = label ? document.getElementById(label.htmlFor) : null;
            control?.click();
            return control !== null;
        })()
    JS, json_encode($label));
}

function exportFixture(): void
{
    // The server runs in-process, so the fake disk keeps the files out of the working tree.
    Storage::fake('local');

    User::factory()->create(['email' => 'ada@example.com', 'name' => 'Ada']);
    $owner = User::factory()->create(['name' => 'Grace']);

    Project::factory()->create(['name' => 'Wire protocol', 'status' => 'active', 'owner_id' => $owner->id]);
    Project::factory()->create(['name' => 'Renderer', 'status' => 'planned', 'owner_id' => null]);
}

function openProjectExport(string $query = '', string $mode = 'light'): mixed
{
    $page = withoutMotion(visit('/oriel-projects?as=ada@example.com'.$query)->{$mode === 'dark' ? 'inDarkMode' : 'inLightMode'}());
    $page->script(EXPORT_PROBE_JS);

    return awaitDialogOpen($page->click('button:has-text("Export projects")')
        ->assertVisible('[data-slot="dialog-content"] >> text="Columns"'));
}

it('lists the exporter\'s columns, ticked as declared, each with its label', function () {
    exportFixture();

    $page = openProjectExport()
        ->assertValue('[data-slot="dialog-content"] input[placeholder="Owner"]', 'Owner')
        ->assertAttribute('[data-slot="dialog-content"] input[placeholder="Due"]', 'disabled', '')
        ->assertNoJavaScriptErrors();

    expect($page->script('document.querySelector(\'[data-slot="dialog-content"] input[placeholder="Owner"]\').disabled'))->toBeFalse();
});

it('disables a column\'s label when its box is cleared, from the page\'s round trip', function () {
    exportFixture();

    $page = openProjectExport();

    expect($page->script(exportControl('Status enabled')))->toBeTrue();

    $page->assertAttribute('[data-slot="dialog-content"] input[placeholder="Status"]', 'disabled', '');
});

it('exports the searched rows with the reader\'s labels, and offers both files', function () {
    exportFixture();

    $page = openProjectExport('&search=wire');

    $page->script(exportControl('Status enabled'));
    $page->fill('[data-slot="dialog-content"] input[placeholder="Name"]', 'Project')
        ->click('[data-slot="dialog-content"] >> text="Export"')
        ->assertSee('Export completed')
        ->assertSee('Download .csv')
        ->assertSee('Download .xlsx')
        ->assertNoJavaScriptErrors();

    $posted = array_values(array_filter((array) $page->script('window.__exportCalls'), static fn (array $call): bool => $call['method'] === 'POST' && str_contains($call['url'], '/oriel-projects/export/export')));

    expect($posted)->toHaveCount(1)
        ->and($posted[0]['url'])->toContain('search=wire');

    // The toast's button opens its url in a new tab; the url it opens is fetched here.
    $csv = $page->script(<<<'JS'
        (async () => {
            let opened = null;
            window.open = (url) => { opened = url; return null; };
            [...document.querySelectorAll('button')].find((element) => element.textContent.trim() === 'Download .csv').click();
            const response = await fetch(opened, { credentials: 'same-origin' });
            const bytes = new Uint8Array(await response.arrayBuffer());
            // text() drops the byte order mark by the Encoding standard, so the bytes are read too.
            return [response.status, new TextDecoder().decode(bytes), opened, [...bytes.slice(0, 3)]];
        })()
    JS);

    expect($csv[0])->toBe(200)
        ->and(trim($csv[1]))->toBe("Project,Owner,Tasks\n\"Wire protocol\",Grace,0")
        ->and($csv[3])->toBe([0xEF, 0xBB, 0xBF])
        ->and($csv[2])->toContain('signature=')
        ->and(Export::query()->sole()->successful_rows)->toBe(1);
});

it('passes accessibility with the export modal open, in both modes', function (string $mode) {
    exportFixture();

    openProjectExport('', $mode)->assertNoAccessibilityIssues();
})->with(['light', 'dark']);

it('passes accessibility with the completed notification up, in both modes', function (string $mode) {
    exportFixture();

    $page = openProjectExport('', $mode)
        ->click('[data-slot="dialog-content"] >> text="Export"')
        ->assertSee('Download .csv');

    awaitDialogClosed($page)->assertNoAccessibilityIssues();
})->with(['light', 'dark']);
