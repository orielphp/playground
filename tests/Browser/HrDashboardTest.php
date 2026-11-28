<?php

declare(strict_types=1);

use Database\Seeders\HrProjectsSeeder;
use Database\Seeders\HrSeeder;

// The HR dashboard in a browser, over the seeded HR and Projects data: the lazy widgets land, every
// chart canvas paints, and the band lays the stats four a row over the charts two a row at 1280, one
// of each at 390. Each widget's figures are tests/Feature/HR/HrDashboardTest.php.

/** Painted pixels on each chart's canvas, and the track counts of the stats and charts grids. */
const HR_DASHBOARD_PAINT = <<<'JS'
    (() => {
        const painted = (canvas) => {
            const { data } = canvas.getContext('2d').getImageData(0, 0, canvas.width, canvas.height);
            for (let i = 3; i < data.length; i += 4) { if (data[i] > 0) { return true; } }
            return false;
        };
        const tracks = (element) => getComputedStyle(element).gridTemplateColumns.split(' ').length;
        const grid = (element) => { let node = element.parentElement; while (getComputedStyle(node).display !== 'grid') { node = node.parentElement; } return node; };
        const root = document.scrollingElement;
        return {
            stats: document.querySelectorAll('[data-slot="stat"]').length,
            charts: [...document.querySelectorAll('[data-slot="chart-canvas"] canvas')].map(painted),
            statTracks: tracks(grid(document.querySelector('[data-slot="stat"]'))),
            chartTracks: tracks(grid(document.querySelector('[data-slot="chart"]'))),
            overflow: root.scrollWidth - root.clientWidth,
        };
    })()
JS;

it('paints every chart and lays the widgets out four stats and two charts a row at 1280, one of each at 390', function () {
    $this->seed([HrSeeder::class, HrProjectsSeeder::class]);

    $page = withoutMotion(visit('/hr'));
    resizeAndSettle($page, 1280, 900)->assertSee('Budget Burn Rate');

    eventually(fn () => expect($page->script(HR_DASHBOARD_PAINT))->toBe([
        'stats' => 4, 'charts' => array_fill(0, 4, true), 'statTracks' => 4, 'chartTracks' => 2, 'overflow' => 0,
    ]));

    $page->assertNoAccessibilityIssues();

    resizeAndSettle($page, 390, 844);

    eventually(fn () => expect(array_intersect_key($page->script(HR_DASHBOARD_PAINT), array_flip(['statTracks', 'chartTracks', 'overflow'])))->toBe([
        'statTracks' => 1, 'chartTracks' => 1, 'overflow' => 0,
    ]));

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('holds the widget band\'s height with its placeholders, so the landed widgets move nothing', function (int $width) {
    $this->seed([HrSeeder::class, HrProjectsSeeder::class]);

    // The probe holds the band's read before the dashboard's first request: it is opened from another page.
    $page = withoutMotion(visit('/oriel-check'))->assertSee('Oriel link check');
    resizeAndSettle($page, 1280, 900);
    $page->script(holdBackgroundReads('^$'));
    $page->click('[aria-label="Main"] a[href$="/hr"]');
    eventually(fn () => expect(collect(backgroundReadRequests($page))->where('held', true)->pluck('partial')->filter()->values()->all())->toHaveCount(1));
    // The sidebar's link is drawn from desktop width, so a phone's placeholder is measured once the window narrows.
    resizeAndSettle($page, $width, 900);

    $band = <<<'JS'
        (() => {
            const band = document.querySelector('[data-probe-band]') ?? document.querySelector('[data-slot="region-skeleton"]').closest('[data-slot="grid"], .grid')?.parentElement?.closest('.grid');
            band?.setAttribute('data-probe-band', '');
            const box = band.getBoundingClientRect();
            return { height: Math.round(box.height), skeletons: band.querySelectorAll('[data-slot="region-skeleton"]').length };
        })()
        JS;

    $held = $page->script($band);
    $page->script('window.__bgRelease(); true');
    eventually(fn () => expect($page->script(HR_DASHBOARD_PAINT)['charts'])->toBe(array_fill(0, 4, true)));
    $landed = $page->script($band);

    expect($held['skeletons'])->toBeGreaterThan(0)
        ->and($landed['skeletons'])->toBe(0)
        ->and($landed['height'])->toBe($held['height']);
})->with([390, 1280]);
