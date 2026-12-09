<?php

declare(strict_types=1);

use Oriel\Oriel\Page;

// The column footer row (ADR-0174) where only a browser proves it: a centred column's footer
// content shares its centre with the header's text, several nodes stack, and a footer action does
// its work as a request with no row key. The wire is tests/Feature/OrielColumnFooterTest.php, the
// row's structure and stacked layout the renderer's table-column-footer test.

it('centres a footer under its alignCenter column, and an action there acts on the whole column', function () {
    $page = resizeAndSettle(withoutMotion(visit('/oriel-column-footer'))->assertSee('Whole plan'), 1400);

    // The header's painted text box, not the th box, is what the footer must line up with.
    $boxes = $page->script(<<<'JS'
        (() => {
            const header = document.querySelector('thead [data-oriel-col-key="plan_pro"]');
            const range = document.createRange();
            range.selectNodeContents(header.querySelector('span'));
            const text = range.getBoundingClientRect();
            const rect = (node) => node.getBoundingClientRect();

            return {
                header: text.left + text.width / 2,
                buttons: [...document.querySelectorAll('tfoot [data-oriel-footer-key="plan_pro"] button')].map((button) => ({
                    centre: rect(button).left + rect(button).width / 2,
                    top: rect(button).top,
                    bottom: rect(button).bottom,
                })),
                cells: document.querySelectorAll('tfoot td').length,
                bodyCells: document.querySelector('tbody tr').querySelectorAll('td').length,
            };
        })()
    JS);

    expect($boxes['buttons'])->toHaveCount(2)
        ->and($boxes['cells'])->toBe($boxes['bodyCells']);

    foreach ($boxes['buttons'] as $button) {
        expect(abs($boxes['header'] - $button['centre']))->toBeLessThanOrEqual(1);
    }

    // Stacked: the second sits below the first, a gap between.
    expect($boxes['buttons'][1]['top'])->toBeGreaterThan($boxes['buttons'][0]['bottom']);

    $pro = '[...document.querySelectorAll(\'tbody td:nth-child(2) [role="checkbox"]\')].map((box) => box.getAttribute(\'aria-checked\'))';

    expect($page->script($pro))->toBe(['false', 'false', 'false']);

    $page->script(<<<'JS'
        (() => {
            window.__posts = [];
            const open = XMLHttpRequest.prototype.open;
            XMLHttpRequest.prototype.open = function (method, url) {
                if (String(method).toUpperCase() === 'POST') { window.__posts.push(new URL(String(url), location.href).pathname); }
                return open.apply(this, arguments);
            };
        })()
    JS);

    $page->click('tfoot button:has-text("Enable all")');

    eventually(fn () => expect($page->script($pro))->toBe(['true', 'true', 'true']));

    expect($page->script('window.__posts'))->toBe(['/oriel-column-footer/'.Page::CALL_SEGMENT.'/enable-all']);

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});
