<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Laravel\Boost\Install\Skill;
use Laravel\Boost\Install\SkillComposer;
use Laravel\Boost\Services\BrowserLogger;

test('Laravel Boost finds the skills both Oriel packages ship', function (string $name, string $package) {
    // The discovery boost:install and boost:update use. It writes nothing.
    $skill = app(SkillComposer::class)->skills()->get($name);

    expect($skill)->toBeInstanceOf(Skill::class)
        ->and($skill->package)->toBe($package)
        ->and($skill->description)->not->toBeEmpty();

    preg_match_all('/\]\((references\/[\w.-]+)\)/', (string) file_get_contents($skill->path.'/SKILL.md'), $links);

    expect($links[1])->not->toBeEmpty()
        ->each(fn ($link) => $link->and($skill->path.'/'.$link->value)->toBeFile());
})->with([
    ['oriel-development', 'oriel/oriel'],
    ['oriel-vue3-development', '@orielphp/vue3'],
]);

// The browser suite serves pages under APP_ENV=testing, where Boost does not boot.
test('a served page carries no Boost browser logger', function () {
    // The marker is the one Boost's own injector looks for.
    expect(BrowserLogger::getScript())->toContain('browser-logger-active');

    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('browser-logger-active', false);

    // Registered together with the script injector, which a test's request cannot show.
    expect(Route::has('boost.browser-logs'))->toBeFalse();
});
