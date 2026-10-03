<?php

use Illuminate\Support\Facades\Route;
use Inertia\DevTools\DevTools;
use Inertia\Inertia;

beforeEach(function (): void {
    Route::middleware('web')->get('/_probe/initial-page', fn () => Inertia::render('OrielPage', [
        'note' => '</script><img src=x onerror=alert(1)>',
        'big' => PHP_INT_MAX,
        'plain' => 7,
    ]));
});

function initialPageScript(string $html): string
{
    preg_match('#<script data-page="app" type="application/json">(.*?)</script>#s', $html, $match);

    return $match[1] ?? '';
}

it('escapes angle brackets in the initial page JSON so a prop cannot close the script tag', function (): void {
    $script = initialPageScript($this->get('/_probe/initial-page')->getContent());

    expect($script)->not->toBe('')
        ->and($script)->not->toContain('<')
        ->and($script)->not->toContain('>')
        ->and($script)->toContain('\\u003C\\/script\\u003E');

    $page = json_decode($script, true, flags: JSON_THROW_ON_ERROR);

    expect($page['props']['note'])->toBe('</script><img src=x onerror=alert(1)>');
});

it('leaves a large integer a JSON number and adds no BigInt marker or page key at the default config', function (): void {
    $script = initialPageScript($this->get('/_probe/initial-page')->getContent());

    expect($script)->toContain('"big":9223372036854775807')
        ->and($script)->toContain('"plain":7')
        ->and($script)->not->toContain('$bigint')
        ->and($script)->not->toContain('preserveBigIntegers');

    $version = json_decode($script, true, flags: JSON_THROW_ON_ERROR)['version'];
    $json = $this->get('/_probe/initial-page', ['X-Inertia' => 'true', 'X-Inertia-Version' => $version])->getContent();

    expect($json)->toContain('"big":9223372036854775807')
        ->and($json)->not->toContain('$bigint')
        ->and($json)->not->toContain('preserveBigIntegers');
});

it('keeps Inertia DevTools off under the testing environment', function (): void {
    expect(config('inertia.devtools.enabled'))->toBeNull()
        ->and(DevTools::enabled())->toBeFalse();
});
