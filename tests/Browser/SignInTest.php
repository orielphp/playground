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

it('signs the demo account in from a page\'s Sign in row and back to that page, draws its menu and welcome card, and signs out to a guest', function () {
    $this->seed(DemoUserSeeder::class);

    $page = awaitMounted(visit('/blog/categories'));
    $page->script(SIGN_IN_POSTS);

    $page->click('[data-testid="user-login"]');
    eventually(fn () => expect($page->script('location.pathname + location.search'))->toBe('/login?redirect=%2Fblog%2Fcategories'));

    $page->assertSee('Sign in')
        ->assertValue('#email', 'admin@filamentphp.com')
        ->assertValue('#password', 'demo.Filament@2021!')
        ->assertAttribute('#password', 'type', 'password')
        ->assertAttribute('#remember', 'data-state', 'checked')
        ->assertNoAccessibilityIssues();

    $page->click('button[aria-label="Show password"]');
    eventually(fn () => expect($page->script('document.querySelector("#password").type'))->toBe('text'));
    $page->click('button[aria-label="Hide password"]');
    eventually(fn () => expect($page->script('document.querySelector("#password").type'))->toBe('password'));

    $page->click('[data-test="login-button"]');
    eventually(fn () => expect($page->script('location.pathname'))->toBe('/blog/categories'));
    $page->assertAttribute('[data-slot="shell-user-menu-trigger"]', 'aria-label', 'User menu: Demo User')
        ->assertMissing('[data-testid="user-login"]');

    expect($page->script('window.__signInPosts'))->toBe([
        ['path' => '/login', 'xsrf' => true, 'body' => ['email' => 'admin@filamentphp.com', 'password' => 'demo.Filament@2021!', 'remember' => 'on']],
    ]);

    $page->navigate('/');
    $page = awaitMounted($page);
    $page->assertSeeIn('[data-slot="playground-avatar"]', 'DU')
        ->assertAttribute('[data-slot="playground-avatar"]', 'aria-label', 'Demo User')
        ->assertSee('Demo User')
        ->assertNoAccessibilityIssues();
    $page->script(SIGN_IN_POSTS);

    $page->click('[data-slot="shell-user-menu-trigger"]');
    $page->click('[data-slot="shell-sign-out"]');
    eventually(fn () => expect($page->script('document.querySelector(\'[data-testid="user-login"]\') !== null'))->toBeTrue());

    expect($page->script('location.pathname'))->toBe('/')
        ->and($page->script('window.__signInPosts'))->toBe([['path' => '/logout', 'xsrf' => true, 'body' => []]]);
    $page->assertMissing('[data-slot="playground-avatar"]')
        ->assertMissing('[data-slot="shell-user-menu-trigger"]')
        ->assertNoJavaScriptErrors();
});
