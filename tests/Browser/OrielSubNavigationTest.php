<?php

declare(strict_types=1);

use App\Models\Blog\Post;

/**
 * Record sub navigation (core ADR-0167) as it paints: beside the content at the start or the end
 * from lg and above it below, a row of tabs above it at the top, the current page marked, the
 * links in order by keyboard, and axe in each position. The fixture page shows start and end; the
 * Blog's posts show top on their View, Edit and Comments pages.
 */
const SUB_NAV = '[data-slot="sub-navigation-nav"]';
const SUB_NAV_CONTENT = '[data-slot="sub-navigation-content"]';

/** @return array{nav: array<string, float>, content: array<string, float>, overflow: bool} */
function subNavBoxes(mixed $page): array
{
    return $page->script('(() => { const box = (s) => { const r = document.querySelector(s).getBoundingClientRect(); return { left: r.left, right: r.right, top: r.top, bottom: r.bottom, width: r.width }; };'
        .' return { nav: box(\''.SUB_NAV.'\'), content: box(\''.SUB_NAV_CONTENT.'\'), overflow: document.documentElement.scrollWidth > window.innerWidth }; })()');
}

it('paints the start and end columns beside the content on a desktop and above it on a phone, marked, in order by keyboard, and scans clean', function (string $position, string $mode) {
    $page = resizeAndSettle(withoutMotion(visit("/oriel-sub-navigation?position={$position}")->{$mode}()), 1280);

    $page->assertAttribute(SUB_NAV.' a[aria-current="page"]', 'href', "/oriel-sub-navigation?position={$position}")
        ->assertCount(SUB_NAV.' a[aria-current]', 1)
        ->assertNoAccessibilityIssues();

    $desktop = subNavBoxes($page);
    expect($desktop['nav']['width'])->toEqual(224)
        ->and($position === 'start' ? $desktop['nav']['right'] <= $desktop['content']['left'] : $desktop['nav']['left'] >= $desktop['content']['right'])->toBeTrue()
        ->and($desktop['nav']['top'])->toBe($desktop['content']['top']);

    $page->keys(SUB_NAV.' a >> nth=0', ['Tab']);
    expect($page->script('document.activeElement.textContent.trim()'))->toBe('End');
    $page->keys(':focus', ['Tab']);
    expect($page->script('document.activeElement.textContent.trim()'))->toBe('Top')
        ->and($page->script('getComputedStyle(document.activeElement).boxShadow'))->not->toBe('none');

    $phone = subNavBoxes(resizeAndSettle($page, 412));
    expect($phone['nav']['bottom'])->toBeLessThanOrEqual($phone['content']['top'])
        ->and($phone['overflow'])->toBeFalse();
    $page->assertNoAccessibilityIssues();
})->with(['start', 'end'])->with(['light' => 'inLightMode', 'dark' => 'inDarkMode']);

it('paints the Blog post\'s View, Edit and Comments tabs above the page on each, the open one marked, and scans clean', function (string $mode) {
    $post = Post::factory()->create(['title' => 'Writing CSS That Lasts']);

    foreach (['' => 'View', '/edit' => 'Edit', '/comments' => 'Comments'] as $suffix => $current) {
        $page = resizeAndSettle(withoutMotion(visit("/blog/posts/{$post->id}{$suffix}")->{$mode}()), 1280);

        $page->assertSeeIn(SUB_NAV.' a[aria-current="page"]', $current)
            ->assertCount(SUB_NAV.' a', 3)
            ->assertNoAccessibilityIssues();

        $desktop = subNavBoxes($page);
        expect($desktop['nav']['bottom'])->toBeLessThanOrEqual($desktop['content']['top'])
            ->and($desktop['nav']['left'])->toBe($desktop['content']['left']);

        $phone = subNavBoxes(resizeAndSettle($page, 412));
        expect($phone['nav']['bottom'])->toBeLessThanOrEqual($phone['content']['top'])
            ->and($phone['overflow'])->toBeFalse();
    }

    $page->keys(SUB_NAV.' a >> nth=0', ['Tab']);
    expect($page->script('document.activeElement.textContent.trim()'))->toBe('Edit');
})->with(['light' => 'inLightMode', 'dark' => 'inDarkMode']);
