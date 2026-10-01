<?php

use App\Pages\OrielRichTailPage;
use Inertia\Testing\AssertableInertia;

// The rich editor's tail at the server (ADR-0128): the editor's props on the wire, the save that
// keeps exactly what the editor sent, and the display door that reads it back through the belts.
// findFirstNodeOfType() comes from Feature/OrielFormTest.php.

/** @return list<array<string, mixed>> */
function tailNodesOfType(array $tree, string $type): array
{
    $found = [];
    $walk = function (array $node) use (&$walk, &$found, $type): void {
        if (($node['type'] ?? null) === $type) {
            $found[] = $node;
        }

        foreach ([...($node['children'] ?? []), ...array_merge([], ...array_values($node['slots'] ?? []))] as $child) {
            $walk($child);
        }
    };
    $walk($tree);

    return $found;
}

it('serves the editor carrying the tail\'s settings and the page\'s own palette', function () {
    $this->get(route('oriel-rich-tail'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('OrielPage')
            ->where('envelope.schema', function ($schema) {
                $editor = tailNodesOfType(json_decode(json_encode($schema), associative: true), 'rich-editor')[0]['props'];

                expect($editor['textColors'])->toHaveKeys(['brand', 'red', 'blue'])
                    ->and($editor['textColors']['brand'])->toBe(['label' => 'Brand', 'color' => '#0b5cad', 'darkColor' => '#7ab8ff'])
                    ->and($editor)->toMatchArray([
                        'customTextColors' => true,
                        'resizableImages' => true,
                        'editableImageAlt' => true,
                        'stickyToolbar' => true,
                        'stickyPanels' => true,
                        'stickyOffset' => '1rem',
                    ])
                    ->and($editor['translations']['attaching'])->toBe('Uploading the picture')
                    ->and($editor['translations'])->toHaveKeys(['textColor', 'grid', 'details', 'imageAlt', 'imageWidth', 'gridInsert'])
                    ->and(array_merge(...$editor['toolbarButtons']))->toContain('h4', 'lead', 'details', 'grid', 'gridDelete', 'textColor');

                return true;
            }),
        );
});

it('displays the sample through the display door, each colour written from its palette entry', function () {
    $this->get(route('oriel-rich-tail'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('envelope.schema', function ($schema) {
                $entry = tailNodesOfType(json_decode(json_encode($schema), associative: true), 'text-entry')[0]['props']['value']['html'];

                // The page's own brand colour, and v5's red and blue.
                expect($entry)->toContain('data-color="brand" style="--color: #0b5cad; --dark-color: #7ab8ff"')
                    ->and($entry)->toContain('data-color="red" style="--color: oklch(0.577 0.245 27.325); --dark-color: oklch(0.704 0.191 22.216)"')
                    ->and($entry)->toContain('data-color="blue" style="--color: oklch(0.546 0.245 262.881); --dark-color: oklch(0.707 0.165 254.624)"')
                    ->and($entry)->toContain('<div class="oriel-grid" data-cols="3" data-from-breakpoint="md">')
                    ->and($entry)->toContain('<details><summary>More detail</summary><div data-type="detailsContent">')
                    ->and($entry)->toContain('width="96" height="96"')
                    ->and($entry)->toContain('<div class="oriel-lead">');

                return true;
            }),
        );
});

it('keeps exactly what the editor sent and reads it back through the belts', function () {
    $hostile = '<p><span class="oriel-color" data-color="red;position:fixed" style="position:fixed;inset:0">x</span></p>'
        .'<div class="oriel-grid" data-cols="99"><div class="oriel-grid-col" data-col-span="0"><p>g</p></div></div>'
        .'<p class="oriel-lead"><img src="/favicon.svg" alt="a" width="100000"></p>'
        .'<script>window.__xss = true</script>';

    $this->from(route('oriel-rich-tail'))
        ->post(route('oriel-rich-tail.store'), ['body' => $hostile])
        ->assertRedirect(route('oriel-rich-tail'))
        ->assertSessionHasNoErrors()
        // Verbatim: sanitizing on the way in is lossy, so the belts are owed on the way out.
        ->assertSessionHas(OrielRichTailPage::SESSION_KEY, $hostile);

    $this->withSession([OrielRichTailPage::SESSION_KEY => $hostile])
        ->get(route('oriel-rich-tail'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('envelope.schema', function ($schema) {
                $html = tailNodesOfType(json_decode(json_encode($schema), associative: true), 'text-entry')[0]['props']['value']['html'];

                expect($html)->not->toContain('<script')
                    ->and($html)->not->toContain('position')
                    ->and($html)->not->toContain('data-cols')
                    ->and($html)->not->toContain('data-col-span')
                    ->and($html)->not->toContain('width="100000"')
                    ->and($html)->not->toContain('oriel-lead')
                    // The positive controls: the elements and the attributes that were fine stay.
                    ->and($html)->toContain('class="oriel-grid"')
                    ->and($html)->toContain('<img src="/favicon.svg" alt="a" />');

                return true;
            }),
        );
});

it('says back what it saved as plain text, resolved through the same door', function () {
    $this->from(route('oriel-rich-tail'))
        ->post(route('oriel-rich-tail.store'), ['body' => '<h2>Notes</h2><p>One <span class="oriel-color" data-color="red">red</span> line.</p>'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('oriel::notifications', fn (array $notifications): bool => str_contains(json_encode($notifications), 'Notes\\n\\nOne red line.'));
});

it('refuses a body that is not a string', function () {
    $this->from(route('oriel-rich-tail'))
        ->post(route('oriel-rich-tail.store'), ['body' => ['<p>x</p>']])
        ->assertRedirect(route('oriel-rich-tail'))
        ->assertSessionHasErrors('body');
});

it('displays a document over the 20,000 byte window without failing, reading its opening part', function () {
    $long = '<p>'.str_repeat('a', 30_000).'</p>';

    $this->withSession([OrielRichTailPage::SESSION_KEY => $long])
        ->get(route('oriel-rich-tail'))
        ->assertOk();
});
