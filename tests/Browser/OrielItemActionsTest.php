<?php

use Oriel\Oriel\Actions\MountedItem;

/*
 * ADR-0119: actions drawn in every item of a repeater and a builder. A click is a non-navigating
 * write carrying the list's rows and the item's position, which is something the client does, so
 * the pins read the request bodies (rule 9) beside what the reader sees.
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
    $page = itemPage();
    $page->resize($width, 900);
    $page->wait(0.3);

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

it('paints an invalid member on its own item and posts the list and the position', function () {
    $page = itemPage()
        ->click(itemAction('members', 2, 'Send invite'))
        ->assertNoJavaScriptErrors();

    $page->assertScript('document.querySelectorAll(\'[data-oriel-repeater="members"] [data-slot="oriel-repeater-item"]\')[2].querySelector(\'input\').getAttribute(\'aria-invalid\')', 'true');

    $body = itemBodies($page, '/oriel-item-actions/invite')[0];

    expect($body[MountedItem::REQUEST_KEY]['field'])->toBe('members')
        ->and($body[MountedItem::REQUEST_KEY]['index'])->toBe(2)
        ->and(array_column($body[MountedItem::REQUEST_KEY]['state'], 'email'))->toBe(['ada@example.test', 'grace@example.test', 'not-an-email'])
        ->and($body['_oriel_arguments'])->toBeString()
        ->and($body)->not->toHaveKey('_oriel_parents');

    // The positive control: a valid member is invited, and nothing paints invalid.
    itemPage()->click(itemAction('members', 0, 'Send invite'))->assertSee('Invite sent')->assertSee('Welcome aboard: ada@example.test');
});

it('writes the answered rows over the list without leaving the page', function () {
    $page = itemPage()->assertScript('window.location.pathname', ITEM_PAGE);
    $page->script("document.querySelectorAll('[data-oriel-repeater=\"members\"] [data-slot=\"oriel-repeater-item\"]')[0].querySelector('input').focus()");

    $page->click(itemAction('members', 1, 'Move to top'))->assertSee('Moved to the top');

    expect(itemValues($page, 'members'))->toBe(['grace@example.test', 'ada@example.test', 'not-an-email']);
    $page->assertScript('window.location.pathname', ITEM_PAGE);

    // The click names the position the item holds NOW: the moved item is first, and Ada is second.
    $page->click(itemAction('members', 1, 'Move to top'))->wait(1);

    expect(itemBodies($page, '/oriel-item-actions/top')[1][MountedItem::REQUEST_KEY]['index'])->toBe(1)
        ->and(itemValues($page, 'members'))->toBe(['ada@example.test', 'grace@example.test', 'not-an-email']);
});

it('asks before removing a member and posts nothing when declined', function () {
    $page = itemPage()->click(itemAction('members', 0, 'Remove access'))->assertSee('Remove this member?');

    $page->click('[role="alertdialog"] button:has-text("Cancel")');

    expect(itemBodies($page, '/oriel-item-actions/revoke'))->toBe([])
        ->and(itemValues($page, 'members'))->toHaveCount(3);

    $page->click(itemAction('members', 0, 'Remove access'))->click('[role="alertdialog"] button:has-text("Remove")')->assertSee('Member removed');

    expect(itemValues($page, 'members'))->toBe(['grace@example.test', 'not-an-email'])
        ->and(itemBodies($page, '/oriel-item-actions/revoke'))->toHaveCount(1);
});

it('reads the position of a member the reader just added', function () {
    $page = itemPage()->click('[data-oriel-repeater="members"] [data-slot="oriel-repeater-add"]');
    $page->script("var items = document.querySelectorAll('[data-oriel-repeater=\"members\"] [data-slot=\"oriel-repeater-item\"]'); items[3].querySelector('input').focus()");
    $page->type('[data-oriel-repeater="members"] [data-slot="oriel-repeater-item"]:nth-of-type(4) input[type="email"]', 'new@example.test');
    $page->click(itemAction('members', 3, 'Send invite'))->assertSee('Welcome aboard: new@example.test');

    $body = itemBodies($page, '/oriel-item-actions/invite')[0];

    expect($body[MountedItem::REQUEST_KEY]['index'])->toBe(3)
        ->and($body[MountedItem::REQUEST_KEY]['state'])->toHaveCount(4);
});

it('acts in a simple list, a table list and a builder', function () {
    $page = itemPage()->click(itemAction('tags', 1, 'Shout'))->assertSee('Shouted');
    expect(itemValues($page, 'tags'))->toBe(['alpha', 'BETA', 'gamma']);

    $page->click(itemAction('costs', 0, 'Double'))->assertSee('Doubled');
    expect(itemValues($page, 'costs'))->toBe(['Venue', 'Catering']);
    $page->assertScript('document.querySelectorAll(\'[data-oriel-repeater="costs"] [data-slot="oriel-repeater-item"]\')[0].querySelectorAll(\'input\')[1].value', '2400');

    $page->click(itemAction('blocks', 1, 'Pin to top'))->assertSee('Pinned');
    expect(itemValues($page, 'blocks'))->toBe(['Retro notes', 'Kick-off notes']);
});

// ADR-0120: the roster is addable(false) and deletable(false). A handler answering with a longer or
// shorter list is refused by fillState() as a 422 naming the field, and the field paints the reason
// with the list unchanged. The request is what the client sent (rule 9); the moved answer is the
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

it('moves a roster member, which neither flag forbids', function () {
    $page = itemPage()->click(itemAction('roster', 1, 'First'))->assertSee('Moved first');

    expect(itemValues($page, 'roster'))->toBe(['Grace', 'Ada']);
});
