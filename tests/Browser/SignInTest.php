<?php

declare(strict_types=1);

use Database\Seeders\DemoUserSeeder;

// The optional sign in where only a browser proves it: the Sign in row returns to its page, the filled in form, Show
// password, the requests the form and Sign out really send, and the Sign in page and the signed in welcome page scanned.
// What the server does is tests/Feature/Auth/SignInTest.php.

/** Records every POST: its path, its decoded JSON body and whether it carried the XSRF header. */
const SIGN_IN_POSTS = <<<'JS'
    (() => {
        window.__signInPosts = [];
        const open = XMLHttpRequest.prototype.open;
        const setHeader = XMLHttpRequest.prototype.setRequestHeader;
        const send = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.open = function (method, url) { this.__post = { method: String(method).toUpperCase(), path: new URL(String(url), location.href).pathname, xsrf: false }; return open.apply(this, arguments); };
        XMLHttpRequest.prototype.setRequestHeader = function (name, value) { if (this.__post && String(name).toLowerCase() === 'x-xsrf-token' && value) this.__post.xsrf = true; return setHeader.call(this, name, value); };
        XMLHttpRequest.prototype.send = function (body) {
            if (this.__post && this.__post.method === 'POST') {
                let data = null;
                try { data = JSON.parse(body); } catch (e) {}
                window.__signInPosts.push({ path: this.__post.path, xsrf: this.__post.xsrf, body: data });
            }
            return send.apply(this, arguments);
        };
    })()
JS;

it('signs the demo account in from a page\'s Sign in row and back to that page, draws its menu and account widget, and signs out to a guest from the widget and from the menu', function () {
    $this->seed(DemoUserSeeder::class);

    $page = awaitMounted(visit('/blog/categories'));
    $page->script(SIGN_IN_POSTS);

    $page->click('[data-testid="user-login"]');
    eventually(fn () => expect($page->script('location.pathname + location.search'))->toBe('/login?redirect=%2Fblog%2Fcategories'));
    // autofocus(): the email field takes focus as the page mounts after an Inertia visit.
    eventually(fn () => expect($page->script("document.activeElement === document.querySelector('input[type=email]')"))->toBeTrue());

    // The playground's brand (the sidebar header's mark and name) above the heading, as v5's simple page draws it (hasLogo() true).
    $page->assertSeeIn('[data-slot="simple-brand"] a[href="/"]', 'Oriel')
        ->assertSeeIn('[data-slot="simple-brand"] a[href="/"]', 'Playground')
        ->assertSeeIn('[data-slot="simple-main"] h1', 'Sign in')
        ->assertValue('input[type="email"]', 'admin@filamentphp.com')
        ->assertValue('input[autocomplete="current-password"]', 'demo.Filament@2021!')
        ->assertAttribute('input[autocomplete="current-password"]', 'type', 'password')
        ->assertAttribute('[role="checkbox"]', 'data-state', 'checked')
        ->assertNoAccessibilityIssues();

    $page->click('button[aria-label="Show password"]');
    eventually(fn () => expect($page->script('document.querySelector(\'input[autocomplete="current-password"]\').type'))->toBe('text'));
    $page->click('button[aria-label="Hide password"]');
    eventually(fn () => expect($page->script('document.querySelector(\'input[autocomplete="current-password"]\').type'))->toBe('password'));

    $page->click('[data-slot="simple-main"] button[type="submit"]');
    eventually(fn () => expect($page->script('location.pathname'))->toBe('/blog/categories'));
    $page->assertAttribute('[data-slot="shell-user-menu-trigger"]', 'aria-label', 'User menu: Demo User')
        ->assertMissing('[data-testid="user-login"]');

    expect($page->script('window.__signInPosts'))->toBe([
        ['path' => '/login', 'xsrf' => true, 'body' => ['email' => 'admin@filamentphp.com', 'password' => 'demo.Filament@2021!', 'remember' => true]],
    ]);

    $page->navigate('/');
    $page = awaitMounted($page);
    $page->assertSeeIn('[data-slot="account-widget-initials"]', 'DU')
        ->assertSeeIn('[data-slot="account-widget-name"]', 'Demo User')
        ->assertNoAccessibilityIssues();
    $page->script(SIGN_IN_POSTS);

    $page->click('[data-slot="account-widget-logout"]');
    eventually(fn () => expect($page->script('document.querySelector(\'[data-testid="user-login"]\') !== null'))->toBeTrue());

    expect($page->script('location.pathname'))->toBe('/')
        ->and($page->script('window.__signInPosts'))->toBe([['path' => '/logout', 'xsrf' => true, 'body' => []]]);
    $page->assertMissing('[data-slot="account-widget"]')
        ->assertMissing('[data-slot="shell-user-menu-trigger"]');

    // The shell's user menu signs out too: sign in again from the welcome page's guest card and leave through the menu.
    $page->click('[data-testid="user-login"]');
    eventually(fn () => expect($page->script('location.pathname'))->toBe('/login'));
    $page->click('[data-slot="simple-main"] button[type="submit"]');
    eventually(fn () => expect($page->script('document.querySelector(\'[data-slot="account-widget"]\') !== null'))->toBeTrue());
    // The recorder is still installed (no full page load since), so only its list is emptied.
    $page->script('window.__signInPosts = []');

    $page->click('[data-slot="shell-user-menu-trigger"]');
    $page->click('[data-slot="shell-sign-out"]');
    eventually(fn () => expect($page->script('document.querySelector(\'[data-testid="user-login"]\') !== null'))->toBeTrue());

    expect($page->script('window.__signInPosts'))->toBe([['path' => '/logout', 'xsrf' => true, 'body' => []]]);
    $page->assertMissing('[data-slot="account-widget"]')
        ->assertNoJavaScriptErrors();
});

it('keeps the playground\'s brand above the Sign in heading after a refused sign in', function () {
    $this->seed(DemoUserSeeder::class);

    $page = awaitMounted(visit('/login'));
    $page->assertSeeIn('[data-slot="simple-brand"] a[href="/"]', 'Oriel')
        ->assertSeeIn('[data-slot="simple-brand"] a[href="/"]', 'Playground');

    $page->script('document.querySelector(\'input[autocomplete="current-password"]\').value = ""');
    $page->type('input[autocomplete="current-password"]', 'not the password');
    $page->click('[data-slot="simple-main"] button[type="submit"]');
    eventually(fn () => expect($page->script('document.body.innerText.includes("These credentials do not match our records.")'))->toBeTrue());

    $page->assertSeeIn('[data-slot="simple-brand"] a[href="/"]', 'Oriel')
        ->assertSeeIn('[data-slot="simple-brand"] a[href="/"]', 'Playground')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('draws the Sign in button across the card and focuses the email field on arrival', function (string $mode, int $width) {
    $page = resizeAndSettle(awaitMounted(visit('/login')->{$mode === 'dark' ? 'inDarkMode' : 'inLightMode'}()), $width);

    $boxes = $page->script(<<<'JS'
        (() => {
            const box = (element) => { const rect = element.getBoundingClientRect(); return [Math.round(rect.left), Math.round(rect.width)]; };
            return {
                button: box(document.querySelector('[data-slot="simple-main"] button[type="submit"]')),
                field: box(document.querySelector('[data-slot="simple-main"] input[type="email"]')),
                focused: document.activeElement === document.querySelector('[data-slot="simple-main"] input[type="email"]'),
                page: document.documentElement.scrollWidth <= window.innerWidth,
            };
        })()
        JS);

    // v5's Login has full width form actions: the button spans the fields' width, not its label's.
    expect($boxes['button'][0])->toEqualWithDelta($boxes['field'][0], 1)
        ->and($boxes['button'][1])->toEqualWithDelta($boxes['field'][1], 1)
        ->and($boxes['focused'])->toBeTrue()
        ->and($boxes['page'])->toBeTrue();
    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
})->with(['light', 'dark'])->with([1280, 390]);
