<?php

declare(strict_types=1);

use App\Models\Project;

// The fixture page app/Pages/OrielScriptUrlsPage.php: the renderer neither follows nor draws a javascript:
// url (core ADR-0008 amendment of 2026-12-01), proven in Chromium's own url parser. Each refused control
// sits beside a hash link the renderer follows, which is the settled signal the negative waits on.

it('follows no script url from a url action, a column link or a notification button, and follows the hash links beside them', function (string $mode) {
    Project::factory()->create(['name' => 'Apollo', 'status' => 'open']);
    $page = withoutMotion(visit('/oriel-script-urls')->{$mode}())->assertSee('Apollo');
    $page->script('window.__stayed = true;');

    expect($page->script('[...document.querySelectorAll("a[href]")].filter((link) => /script:/i.test(link.getAttribute("href"))).length'))->toBe(0)
        ->and($page->script('document.querySelector(\'a[href="#column-followed"]\') !== null'))->toBeTrue();

    $page->click('button:has-text("Script action"), a:has-text("Script action")')
        ->click('button:has-text("Safe action"), a:has-text("Safe action")');
    eventually(fn () => expect($page->script('location.hash'))->toBe('#action-followed'));

    $page->click('td:has-text("Apollo")')->click('a[href="#column-followed"]');
    eventually(fn () => expect($page->script('location.hash'))->toBe('#column-followed'));

    // A toast's action closes its toast, so each button gets its own.
    $page->click('button:has-text("Notify")')->assertSeeIn('[data-sonner-toast]', 'Script link')
        ->click('[data-sonner-toast] button:has-text("Script button")');
    eventually(fn () => expect($page->script('document.querySelectorAll("[data-sonner-toast]").length'))->toBe(0));
    $page->click('button:has-text("Notify")')->assertSeeIn('[data-sonner-toast]', 'Script link');
    $page->assertNoAccessibilityIssues();
    $page->click('[data-sonner-toast] button:has-text("Safe button")');
    eventually(fn () => expect($page->script('location.hash'))->toBe('#notification-followed'));

    expect($page->script('window.__ran === undefined && window.__stayed === true && location.pathname'))->toBe('/oriel-script-urls');

    $page->assertNoJavaScriptErrors();
})->with(['light' => 'inLightMode', 'dark' => 'inDarkMode']);
