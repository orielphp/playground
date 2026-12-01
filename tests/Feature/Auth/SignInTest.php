<?php

use App\Models\User;
use App\Support\DemoNotifiable;
use Database\Seeders\DemoUserSeeder;
use Database\Seeders\ShopSeeder;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;

// The optional sign in, as the demo's (filamentphp/demo `app/Filament/Pages/Auth/Login.php`): the guest keeps every
// page, the Sign in page fills in the demo's account, and a signed in reader can sign out again.

function signInEnforceCsrf(): void
{
    app()->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    });
}

/** @return array{email: string, password: string, remember?: string} */
function demoCredentials(array $overrides = []): array
{
    return [...['email' => DemoUserSeeder::EMAIL, 'password' => DemoUserSeeder::PASSWORD], ...$overrides];
}

beforeEach(function (): void {
    $this->seed(DemoUserSeeder::class);
});

it('seeds the demo\'s one account once, however often the seeder runs', function () {
    $this->seed(DemoUserSeeder::class);

    $user = User::query()->where('email', 'admin@filamentphp.com')->sole();

    expect($user->name)->toBe('Demo User')
        ->and($user->role)->toBe('admin')
        ->and(Hash::check('demo.Filament@2021!', $user->password))->toBeTrue()
        ->and($user->email_verified_at)->not->toBeNull();
});

it('gives the demo account its own notifications, the reader\'s mix and the Shop\'s six "New order" ones, once however often the seeders run', function () {
    $reader = User::factory()->create(['email' => DemoNotifiable::EMAIL]);
    $this->seed(ShopSeeder::class);
    $this->seed(DemoUserSeeder::class);

    $account = User::query()->where('email', DemoUserSeeder::EMAIL)->sole();
    $titles = $account->notifications()->get()->pluck('data.title');

    expect($titles)->toHaveCount(12)
        ->and($titles->countBy()->all())->toBe(['New order' => 6, 'Nightly backup finished' => 1, 'Adapter drift detected' => 1, 'Deployment failed' => 1, 'New teammate joined' => 1, 'Invoice paid' => 1, 'Weekly digest' => 1])
        ->and($account->unreadNotifications()->count())->toBe(9)
        // The demo reader keeps exactly what it had: six orders a Shop run, nothing of the account's.
        ->and($reader->notifications()->where('data->title', '!=', 'New order')->count())->toBe(0);
});

it('serves the Sign in page as Oriel\'s simple page with the demo\'s credentials filled in, Show password and Remember me on', function () {
    $page = $this->get('/login')->assertOk()->viewData('page');
    $schema = $page['props']['envelope']['schema'];
    $form = findFirstNodeOfType($schema, 'form');

    expect($page['component'])->toBe('OrielSimplePage')
        ->and($page['props']['title'])->toBe('Login')
        ->and($page['props']['heading'])->toBe('Sign in')
        ->and($form['props']['action'])->toBe('/login')
        // v5's Login: full width form actions, the email autocompleted and autofocused, the password autocompleted as current-password.
        ->and($page['props']['fullWidthFormActions'] ?? null)->toBeTrue()
        ->and(findFirstNodeNamed($schema, 'text-input', 'email')['props'])->toMatchArray(['default' => 'admin@filamentphp.com', 'required' => true, 'autocomplete' => 'on', 'autofocus' => true])
        ->and(findFirstNodeNamed($schema, 'text-input', 'email')['props'])->not->toHaveKey('extraInputAttributes')
        ->and(findFirstNodeNamed($schema, 'text-input', 'password')['props'])->toMatchArray(['default' => 'demo.Filament@2021!', 'inputType' => 'password', 'revealable' => true, 'autocomplete' => 'current-password'])
        ->and(findFirstNodeNamed($schema, 'text-input', 'password')['props'])->not->toHaveKey('extraInputAttributes')
        ->and(findFirstNodeNamed($schema, 'checkbox', 'remember')['props']['default'])->toBeTrue();
});

it('signs the demo account in with a new session id, to the welcome page', function () {
    $this->get('/login');
    $before = session()->getId();

    $this->post('/login', demoCredentials())->assertRedirect('/');

    $this->assertAuthenticatedAs(User::query()->where('email', DemoUserSeeder::EMAIL)->sole());
    expect(session()->getId())->not->toBe($before);
});

it('sets the remember cookie only when Remember me is ticked', function () {
    $this->post('/login', demoCredentials(['remember' => 'on']))->assertCookie(Auth::guard()->getRecallerName());
    $this->post('/logout');

    $this->post('/login', demoCredentials())->assertCookieMissing(Auth::guard()->getRecallerName());
});

it('draws one error on the email field, the same for a wrong password as for an unknown address', function () {
    $wrongPassword = $this->from('/login')->post('/login', demoCredentials(['password' => 'nope']));
    $unknownEmail = $this->from('/login')->post('/login', demoCredentials(['email' => 'nobody@example.com']));

    foreach ([$wrongPassword, $unknownEmail] as $response) {
        $response->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => 'These credentials do not match our records.'])
            ->assertSessionDoesntHaveErrors('password');
    }
    $this->assertGuest();
});

it('throttles the sixth attempt in a minute, even with the right password', function () {
    foreach (range(1, 5) as $attempt) {
        $this->post('/login', demoCredentials(['password' => 'nope']));
    }

    $this->post('/login', demoCredentials())->assertTooManyRequests();
    $this->assertGuest();
});

it('returns a guest who followed Sign in from a page to that page, query string and all', function () {
    $this->get('/login?redirect='.urlencode('/shop/products?page=2'));

    $this->post('/login', demoCredentials())->assertRedirect(url('/shop/products?page=2'));
});

it('returns a guest sent to sign in by a page that needs a reader to that page', function () {
    $this->get('/settings/profile')->assertRedirect('/login');

    $this->post('/login', demoCredentials())->assertRedirect(url('/settings/profile'));
});

it('refuses a return url that leaves the site', function (string $redirect) {
    $this->get('/login?redirect='.urlencode($redirect))->assertOk();

    $this->post('/login', demoCredentials())->assertRedirect('/');
})->with(['//evil.example/path', 'https://evil.example/path', '/\\evil.example/path', 'javascript:alert(1)', 'evil.example']);

it('refuses a sign in and a sign out carrying no CSRF token', function () {
    signInEnforceCsrf();

    $this->post('/login', demoCredentials())->assertStatus(419);
    $this->assertGuest();

    $user = User::query()->where('email', DemoUserSeeder::EMAIL)->sole();
    $this->actingAs($user)->post('/logout')->assertStatus(419);
    $this->assertAuthenticatedAs($user);
});

it('signs out on a POST only, invalidating the session and regenerating its token, back to the reader\'s page', function () {
    $this->post('/login', demoCredentials());
    session()->put('marker', 'kept until sign out');
    $id = session()->getId();
    $token = session()->token();

    $this->get('/logout')->assertMethodNotAllowed();
    $this->assertAuthenticated();

    $this->withHeader('referer', url('/shop/products?page=2'))->post('/logout')->assertRedirect(url('/shop/products?page=2'));

    $this->assertGuest();
    expect(session()->getId())->not->toBe($id)
        ->and(session()->token())->not->toBe($token)
        ->and(session()->has('marker'))->toBeFalse();
});

it('signs out to the welcome page when the reader\'s page is unknown or another site', function (?string $referer) {
    $this->actingAs(User::query()->where('email', DemoUserSeeder::EMAIL)->sole());

    $this->withHeaders(array_filter(['referer' => $referer]))->post('/logout')->assertRedirect('/');
    $this->assertGuest();
})->with(['no referer' => [null], 'another site' => ['https://evil.example/shop'], 'a look alike host' => [fn (): string => url('/').'.evil.example/shop']]);

it('shares the signed in reader\'s name and nothing secret, and no reader for a guest', function () {
    $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('auth.user', null));

    $this->post('/login', demoCredentials());

    $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('auth.user.name', 'Demo User')
        ->missing('auth.user.password')
        ->missing('auth.user.remember_token')
        ->missing('auth.user.two_factor_secret')
        ->missing('auth.user.two_factor_recovery_codes'));
});

it('keeps every showcase page open to a guest after the sign in arrived', function (string $url) {
    $this->get($url)->assertOk();
    $this->assertGuest();
})->with(['/', '/shop', '/hr', '/shop/products', '/shop/orders/create', '/hr/employees', '/projects', '/blog/posts', '/oriel-users']);

it('fills in the demo\'s password on the guest\'s Sign in page only, never for a signed in reader or on another page', function () {
    $this->get('/')->assertOk()->assertDontSee(DemoUserSeeder::PASSWORD, escape: false);

    $this->post('/login', demoCredentials());

    $this->get('/login')->assertRedirect()->assertDontSee(DemoUserSeeder::PASSWORD, escape: false);
    $this->get('/')->assertOk()->assertDontSee(DemoUserSeeder::PASSWORD, escape: false);
    $this->get('/shop/products')->assertOk()->assertDontSee(DemoUserSeeder::PASSWORD, escape: false);
});
