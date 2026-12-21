<?php

/**
 * The Workspace cluster as it paints: one sidebar item that opens the first member and stays current
 * on all of them, the sub navigation beside the content on each member and a dropdown on a phone,
 * the move between members through it, and axe throughout.
 */
const CLUSTER_SIDEBAR_ITEM = '[data-slot="shell-item"][data-active="true"]';
const CLUSTER_NAV = '[data-slot="sub-navigation-nav"]';
const CLUSTER_PHONE = '[data-slot="sub-navigation-mobile-trigger"]';

it('opens the cluster from the sidebar, keeps its item current on every member, and moves between them through the sub navigation', function (string $mode) {
    $page = resizeAndSettle(withoutMotion(visit('/oriel-check')->{$mode}()), 1280);

    $page->click('a[href="/workspace/overview"]')->assertPathIs('/workspace/overview');
    resizeAndSettle($page, 1280);

    foreach (['Labels' => '/workspace/labels', 'About' => '/workspace/about', 'Overview' => '/workspace/overview'] as $label => $path) {
        $page->click(CLUSTER_NAV.' a[href="'.$path.'"]')->assertPathIs($path);
        resizeAndSettle($page, 1280);

        $page->assertSeeIn(CLUSTER_NAV.' a[aria-current="page"]', $label)
            ->assertCount(CLUSTER_NAV.' a[aria-current]', 1)
            ->assertSeeIn(CLUSTER_SIDEBAR_ITEM, 'Cluster demo')
            ->assertCount(CLUSTER_SIDEBAR_ITEM, 1)
            ->assertNoAccessibilityIssues();
    }

    $boxes = $page->script('(() => { const box = (s) => { const r = document.querySelector(s).getBoundingClientRect(); return { left: r.left, right: r.right, top: r.top, width: r.width }; }; return { nav: box(\''.CLUSTER_NAV.'\'), content: box(\'[data-slot="sub-navigation-content"]\'), overflow: document.documentElement.scrollWidth > window.innerWidth }; })()');
    expect($boxes['nav']['width'])->toEqual(224)
        ->and($boxes['nav']['right'])->toBeLessThanOrEqual($boxes['content']['left'])
        ->and($boxes['nav']['top'])->toBe($boxes['content']['top'])
        ->and($boxes['overflow'])->toBeFalse();
})->with(['light' => 'inLightMode', 'dark' => 'inDarkMode']);

it('draws the cluster as a dropdown on a phone, naming the open member, and scans clean at the end and the top', function (string $position, string $mode) {
    $page = resizeAndSettle(withoutMotion(visit("/workspace/labels?position={$position}")->{$mode}()), 1280);

    $page->assertNoAccessibilityIssues();

    resizeAndSettle($page, 412);
    expect($page->script('document.querySelector(\''.CLUSTER_PHONE.'\').textContent.trim()'))->toBe('Labels')
        ->and($page->script('document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse();

    $page->click(CLUSTER_PHONE);
    eventually(fn () => expect($page->script('[...document.querySelectorAll(\'[role="menu"] a\')].map((a) => a.textContent.trim())'))->toBe(['Overview', 'Labels', 'About']));
    expect($page->script('document.querySelector(\'[role="menu"] a[aria-current="page"]\').textContent.trim()'))->toBe('Labels');
    $page->assertNoAccessibilityIssues();
})->with(['end', 'top'])->with(['light' => 'inLightMode', 'dark' => 'inDarkMode']);
