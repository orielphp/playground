<?php

use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

// The gallery page's banner field on the wire. The client refusing a file that is not an image,
// with nothing sent, is the renderer's tests/retired-oriel-gallery.test.ts.

it('marks the banner an image field that names the image types it accepts, never image/*', function () {
    Storage::fake('public');

    $this->get('/oriel-gallery')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('envelope.schema', function ($schema) {
            $find = function (array $node) use (&$find): ?array {
                if (($node['type'] ?? null) === 'file-upload' && ($node['props']['name'] ?? null) === 'banner') {
                    return $node;
                }

                foreach ([...array_values($node['slots'] ?? []), $node['children'] ?? []] as $children) {
                    foreach ($children as $child) {
                        if (($found = $find($child)) !== null) {
                            return $found;
                        }
                    }
                }

                return null;
            };

            $banner = $find(json_decode(json_encode($schema), true))['props'];

            // The route validates what the field declares, and image/* would accept an SVG, so the
            // list is named (the renderer's own tests cover deriving image/* from the flag alone).
            expect($banner['image'])->toBeTrue()
                ->and($banner['acceptedFileTypes'])->toBe(['image/png', 'image/jpeg', 'image/webp'])
                ->and($banner['translations']['wrong_type'])->toBe('That file type is not accepted.');

            return true;
        }));
});
