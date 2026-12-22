<?php

use App\Models\User;
use Database\Seeders\BlogSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoUserSeeder;
use Database\Seeders\HrProjectsSeeder;
use Database\Seeders\HrSeeder;
use Database\Seeders\ShopSeeder;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Route;
use Oriel\Oriel\Schema\Support\PlaceholderScope;

// Every action a page draws on its call route, posted as a guest and as the demo account. A page's
// getDefaultActionAuthorizationResponse() reaches every action (ADR-0170 amendment): none of the 110 calls drawn
// may be hidden or refused, and only Tipped, whose own authorize() refuses everyone, answers 403.
it('refuses no drawn action of any page to a guest or to the demo account, Tipped apart', function () {
    // Two hundred posts in a row would meet the open writes' throttle, which this walk is not about.
    $this->withoutMiddleware(ThrottleRequests::class);
    $this->seed(DatabaseSeeder::class);
    $this->seed([DemoUserSeeder::class, ShopSeeder::class, HrSeeder::class, HrProjectsSeeder::class, BlogSeeder::class]);

    $pages = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route): bool => in_array('GET', $route->methods(), true) && ! str_contains($route->uri(), '{') && ! str_starts_with($route->uri(), '_'))
        ->map(fn ($route): string => '/'.ltrim($route->uri(), '/'));

    foreach (['guest' => null, 'demo' => DemoUserSeeder::EMAIL] as $email) {
        if ($email !== null) {
            $this->actingAs(User::query()->where('email', $email)->firstOrFail());
        }

        $calls = [];
        foreach ($pages as $page) {
            $response = $this->get($page);
            $view = $response->status() === 200 && is_object($response->original) && method_exists($response->original, 'getData') ? $response->original->getData() : [];
            if (! isset($view['page'])) {
                continue;
            }

            preg_match_all('#"(/[^"]*?/_oriel/call/[^"]*)"#', (string) json_encode($view['page']['props'], JSON_UNESCAPED_SLASHES), $matches);
            foreach ($matches[1] as $url) {
                $calls[str_replace(PlaceholderScope::KEY_PLACEHOLDER, '1', stripslashes($url))] = $page;
            }
        }

        $refused = collect($calls)->filter(fn (string $page, string $url): bool => $this->from($page)->post($url)->status() === 403)->keys()->all();

        expect($calls)->toHaveCount(114)
            ->and($refused)->toBe(['/oriel-call-route/_oriel/call/tipped']);
    }
});
