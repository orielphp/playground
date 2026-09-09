<?php

declare(strict_types=1);

// ADR-0009 layer 4: the check page is static, so this pins its content and the
// full badge palette, proves it renders dark tokens under inDarkMode(), and
// gates the palette on axe-serious in both modes (ADR-0009 amendment / ADR-0010).
it('renders the check page with both version lines and the full badge palette', function () {
    $page = visit('/oriel-check')->inLightMode();

    $page->assertSee('Oriel link check')
        ->assertSee('Core (oriel/oriel):')
        ->assertSee('Renderer (@oriel/vue3):')
        ->assertSee('Rendered by @oriel/vue3')
        ->assertVisible('[data-slot="badge"][data-variant="secondary"]')
        ->assertSeeIn('[data-slot="badge"][data-variant="secondary"]', 'Gray')
        ->assertVisible('[data-slot="badge"][data-variant="destructive"]')
        ->assertSeeIn('[data-slot="badge"][data-variant="destructive"]', 'Danger')
        ->assertVisible('[data-slot="badge"].bg-success')
        ->assertSeeIn('[data-slot="badge"].bg-success', 'Success')
        ->assertVisible('[data-slot="badge"].bg-warning')
        ->assertSeeIn('[data-slot="badge"].bg-warning', 'Warning')
        ->assertVisible('[data-slot="badge"].bg-info')
        ->assertSeeIn('[data-slot="badge"].bg-info', 'Info')
        ->assertAttribute('[data-sonner-toaster]', 'data-theme', 'light')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('renders the check page with dark tokens in dark mode', function () {
    $page = visit('/oriel-check')->inDarkMode();

    $page->assertSee('Oriel link check')
        ->assertVisible('[data-slot="badge"].bg-success')
        ->assertAttribute('[data-sonner-toaster]', 'data-theme', 'dark')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

/**
 * ADR-0077 D4, and the browser layer is not a nicety here: the playground
 * serves a BUILT bundle, so `process.env.NODE_ENV` is "production" and this is
 * the only layer that exercises the production branch end to end. The renderer's
 * unit tests reach it by stubbing the environment, which proves the branch and
 * not the build.
 */
it('tells a reader that a node could not be displayed, without naming its type', function () {
    $page = visit('/oriel-check')->inLightMode();

    $page->assertVisible('[data-slot="oriel-unrenderable-node"]')
        ->assertSee('could not be displayed')
        // The elected half of D4. The type is a developer's identifier, so it
        // stays out of the page a reader is looking at; the console still
        // carries it in both modes.
        ->assertDontSee('playground:deliberately-unregistered')
        // The dev-only fallback must NOT be what shipped here. Without this the
        // assertions above would pass just as happily on a development build,
        // which is the one thing this test exists to tell apart.
        ->assertMissing('[data-oriel-unknown-type]')
        ->assertNoAccessibilityIssues();

    // role=alert, as the ADR-0074 family uses, because a node can sit anywhere
    // in the tree and the notice has to announce wherever it lands.
    expect($page->script('document.querySelector(\'[data-slot="oriel-unrenderable-node"]\').getAttribute("role")'))
        ->toBe('alert');
});

it('draws the unrenderable notice legibly in dark mode too', function () {
    // Its palette is the destructive one the host tunes in BOTH modes, and a
    // contrast regression on it would be invisible to the light-mode test
    // above, which is the reason this scan exists separately.
    visit('/oriel-check')->inDarkMode()
        ->assertVisible('[data-slot="oriel-unrenderable-node"]')
        ->assertSee('could not be displayed')
        ->assertNoAccessibilityIssues();
});

/**
 * ADR-0077 D3, and the browser layer earns its place here for the same reason
 * it does above: the playground serves a BUILT bundle, so this is the only
 * layer where the application's own registry, the application's own components
 * and the production renderer meet.
 *
 * The registered pair and the UNregistered sibling share one page deliberately.
 * Each is the other's positive control: the notice proves the fallback still
 * fires while its neighbours render, and the neighbours prove the notice is not
 * simply what this page does to everything.
 */
it('renders an application-owned node type from the application own registry', function () {
    $page = visit('/oriel-check')->inLightMode();

    $page->assertVisible('[data-slot="playground-stat-card"]')
        ->assertSeeIn('[data-slot="playground-stat-card"]', 'Revenue')
        ->assertSeeIn('[data-slot="playground-stat-card"]', '$1,240')
        ->assertSeeIn('[data-slot="playground-stat-card"]', 'Up 12% on last month')
        // The holder's node, written with Custom::make() rather than a class,
        // resolving through the same registry to a different component.
        ->assertVisible('[data-slot="playground-callout"][data-tone="note"]')
        // And the sibling that is NOT registered still falls back, on this same
        // render. Without this the two assertions above could pass on a page
        // where every node happened to resolve.
        ->assertVisible('[data-slot="oriel-unrenderable-node"]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('renders markup in an application prop as text, never as markup', function () {
    $page = visit('/oriel-check')->inLightMode();

    // The reader sees the characters.
    $page->assertSeeIn('[data-slot="playground-callout"]', '<img src=x onerror="alert(1)">');

    // And the DOM has no element for them. The positive control is the
    // assertion above: the string IS on the page, so this is measuring whether
    // it was parsed rather than whether it arrived.
    expect($page->script('document.querySelectorAll(\'[data-slot="playground-callout"] img\').length'))
        ->toBe(0);

    // Rule 9's other half, read off the payload the client was actually given
    // rather than off the DOM the server could have produced either way.
    // Inertia v3 emits it as the text of a <script data-page> element
    // (vendor/inertiajs/inertia-laravel/src/View/Components/App.php:29), so
    // this is the literal wire, before the renderer has touched it.
    $callout = $page->script(<<<'JS'
        (() => {
            const payload = JSON.parse(document.querySelector('script[data-page]').textContent);
            const find = (node) => node.type === 'playground:callout'
                ? node
                : [...Object.values(node.slots ?? {}), node.children ?? []]
                    .flat()
                    .map(find)
                    .find(Boolean);

            return find(payload.props.envelope.schema);
        })()
    JS);

    expect($callout['props']['body'])
        ->toBe('A prop is data: <img src=x onerror="alert(1)"> arrives as these characters.')
        ->and(array_keys($callout['props']))->toBe(['tone', 'body'])
        ->and($callout)->not->toHaveKey('html');
});

it('renders the application-owned pair legibly in dark mode', function () {
    // Both components use the host's own card and muted tokens, which are
    // tuned per mode, so a contrast regression on either is invisible to the
    // light-mode scan above.
    visit('/oriel-check')->inDarkMode()
        ->assertVisible('[data-slot="playground-stat-card"]')
        ->assertSeeIn('[data-slot="playground-stat-card"]', 'Revenue')
        ->assertVisible('[data-slot="playground-callout"]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});
