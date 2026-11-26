<?php

use Oriel\Oriel\Actions\MountedItem;

/*
 * Actions drawn in every item of a repeater and a builder. A click is a non-navigating write
 * carrying the list's rows and the item's position, which is something the client does, so the
 * pins read the request bodies beside what the reader sees.
 */

const ITEM_PAGE = '/oriel-item-actions';

const ITEM_PROBE_JS = <<<'JS'
(function () {
    if (window.__itemProbe) { return; }
    window.__itemProbe = true;
    window.__itemCalls = [];

    var open = XMLHttpRequest.prototype.open;
    var send = XMLHttpRequest.prototype.send;

    XMLHttpRequest.prototype.open = function (method, url) {
        this.__itemCall = { method: method, url: String(url), body: null };
        return open.apply(this, arguments);
    };
    XMLHttpRequest.prototype.send = function (body) {
        if (this.__itemCall) {
            this.__itemCall.body = typeof body === 'string' ? body : null;
            window.__itemCalls.push(this.__itemCall);
        }
        return send.apply(this, arguments);
    };
})();
JS;

function itemPage(string $mode = 'light'): mixed
{
    $page = withoutMotion(visit(ITEM_PAGE)->{$mode === 'dark' ? 'inDarkMode' : 'inLightMode'}());
    $page->script(ITEM_PROBE_JS);

    return $page;
}

/** @return list<array<string, mixed>> */
function itemBodies(mixed $page, string $path): array
{
    return array_values(array_map(
        static fn (array $call): array => json_decode((string) $call['body'], true) ?? [],
        array_filter((array) ($page->script('window.__itemCalls') ?? []), static fn (array $call): bool => str_ends_with($call['url'], $path)),
    ));
}

function itemValues(mixed $page, string $field): array
{
    return $page->script(<<<JS
        Array.from(document.querySelectorAll('[data-oriel-repeater="{$field}"] [data-slot="oriel-repeater-item"], [data-oriel-builder="{$field}"] [data-slot="oriel-builder-item"]'))
            .map(function (item) { return item.querySelector('input').value; })
        JS);
}

function itemAction(string $field, int $item, string $label): string
{
    return '[data-oriel-repeater="'.$field.'"] [data-slot="oriel-repeater-item"]:nth-of-type('.($item + 1).') button:has-text("'.$label.'"), [data-oriel-builder="'.$field.'"] [data-slot="oriel-builder-item"]:nth-of-type('.($item + 1).') button:has-text("'.$label.'")';
}

it('draws each list\'s actions in every item and passes axe in both modes', function (string $mode) {
    $counts = itemPage($mode)->assertNoAccessibilityIssues()->script(<<<'JS'
        (function () {
            var out = {};
            document.querySelectorAll('[data-oriel-repeater], [data-oriel-builder]').forEach(function (field) {
                var name = field.getAttribute('data-oriel-repeater') || field.getAttribute('data-oriel-builder');
                out[name] = field.querySelectorAll('[data-slot="oriel-item-actions"] button').length;
            });
            return out;
        })()
        JS);

    expect($counts)->toMatchArray(['members' => 9, 'tags' => 3, 'costs' => 2, 'blocks' => 2]);
})->with(['light', 'dark']);

it('keeps each action and the heading inside the item header, at desktop and phone width', function (int $width) {
    $page = resizeAndSettle(itemPage(), $width);

    $fits = $page->script(<<<'JS'
        Array.from(document.querySelectorAll('[data-oriel-repeater="members"] [data-slot="oriel-repeater-item-header"]')).map(function (header) {
            var box = header.getBoundingClientRect();
            var label = header.querySelector('[data-slot="oriel-repeater-item-label"]').getBoundingClientRect();
            var inside = Array.from(header.querySelectorAll('[data-slot="oriel-item-actions"] button, button[aria-label^="Remove item"]')).every(function (button) {
                var b = button.getBoundingClientRect();
                return b.left >= box.left - 0.5 && b.right <= box.right + 0.5 && b.height > 0;
            });
            return { inside: inside, label: label.width > 24, page: document.documentElement.scrollWidth <= window.innerWidth };
        })
        JS);

    expect($fits)->toBe(array_fill(0, 3, ['inside' => true, 'label' => true, 'page' => true]));
})->with([1280, 390]);

it('writes the answered rows over the list without leaving the page', function () {
    $page = itemPage()->assertScript('window.location.pathname', ITEM_PAGE);
    $page->script("document.querySelectorAll('[data-oriel-repeater=\"members\"] [data-slot=\"oriel-repeater-item\"]')[0].querySelector('input').focus()");

    $page->click(itemAction('members', 1, 'Move to top'))->assertSee('Moved to the top');

    expect(itemValues($page, 'members'))->toBe(['grace@example.test', 'ada@example.test', 'not-an-email']);
    $page->assertScript('window.location.pathname', ITEM_PAGE);

    // The click names the position the item holds NOW: the moved item is first, and Ada is second.
    $page->click(itemAction('members', 1, 'Move to top'));

    eventually(fn () => expect(itemValues($page, 'members'))->toBe(['ada@example.test', 'grace@example.test', 'not-an-email'])
        ->and(itemBodies($page, '/oriel-item-actions/top')[1][MountedItem::REQUEST_KEY]['index'])->toBe(1));
});

// The roster is addable(false) and deletable(false). A handler answering with a longer or
// shorter list is refused by fillState() as a 422 naming the field, and the field paints the
// reason with the list unchanged. The request is what the client sent; the moved answer is the
// positive control that the same route family still answers.
it('refuses a roster answer that grows or shrinks the list, and paints the reason on the field', function (string $mode) {
    $page = itemPage($mode)->click(itemAction('roster', 0, 'Copy'))
        ->assertSee('This list takes no new items, so this action cannot add one.')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();

    expect(itemValues($page, 'roster'))->toBe(['Ada', 'Grace'])
        ->and(itemBodies($page, '/oriel-item-actions/roster-copy'))->toHaveCount(1)
        ->and(itemBodies($page, '/oriel-item-actions/roster-copy')[0][MountedItem::REQUEST_KEY]['field'])->toBe('roster');

    $page->click(itemAction('roster', 1, 'Drop'))
        ->assertSee('This list keeps its items, so this action cannot remove one.')
        ->assertNoAccessibilityIssues();

    expect(itemValues($page, 'roster'))->toBe(['Ada', 'Grace']);
    $page->assertScript('window.location.pathname', ITEM_PAGE);
})->with(['light', 'dark']);
