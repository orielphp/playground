<?php

// Server side rendering is a held upgrade: there is no SSR entry, so a page load in dev mode would
// ask the Vite server for a render it cannot make before falling back to the client.
it('keeps server side rendering off while the app has no SSR entry', function (): void {
    $entries = glob(resource_path('js/ssr.*')) ?: [];

    expect(config('inertia.ssr.enabled') === true && $entries === [])->toBeFalse();
});
