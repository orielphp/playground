<?php

use App\Models\Project;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Testing\TestResponse;
use Oriel\Oriel\Page;

// The fixture page app/Pages/OrielCallRoutePage.php, as the server draws and answers it. What the
// browser alone proves about it is tests/Browser/OrielCallRouteTest.php.

/** @return array<string, mixed> */
function callRouteTable(): array
{
    return findFirstNodeOfType(shopProps('/oriel-call-route')['envelope']['schema'], 'table')['props'];
}

it('disables Lock with its refusal as the tooltip on the locked row alone, and points each row\'s Pin at its own url', function () {
    $locked = Project::factory()->create(['name' => 'Locked']);
    $open = Project::factory()->create(['name' => 'Open']);

    $rows = collect(callRouteTable()['rows'])->keyBy('_key');

    expect($rows[(string) $locked->id]['_actionProps']['lock'] ?? null)->toBe(['disabled' => true, 'tooltip' => 'A locked project stays as it is'])
        ->and($rows[(string) $open->id]['_actionProps'])->not->toHaveKey('lock')
        ->and($rows[(string) $locked->id]['_actionProps']['pin']['action'] ?? null)->toBe("/oriel-call-route/pin/{$locked->id}")
        ->and($rows[(string) $open->id]['_actionProps']['pin']['action'] ?? null)->toBe("/oriel-call-route/pin/{$open->id}");

    $this->from('/oriel-call-route')->post("/oriel-call-route/pin/{$open->id}")->assertRedirect('/oriel-call-route');

    expect($open->fresh()->status)->toBe('pinned')
        ->and($locked->fresh()->status)->not->toBe('pinned');
});

it('deletes the rows the bulk delete may and says how many of the selection it deleted', function () {
    $kept = Project::factory()->create(['name' => 'Kept']);
    $gone = Project::factory()->create(['name' => 'Gone']);

    $this->from('/oriel-call-route')->post('/oriel-call-route/'.Page::CALL_SEGMENT.'/deleteBulk?bulk=1', ['mode' => 'explicit', 'records' => [(string) $kept->id, (string) $gone->id]])
        ->assertRedirect('/oriel-call-route')
        ->assertSessionHas('oriel::notifications', fn (array $n): bool => count($n) === 1 && $n[0]['title'] === 'Deleted 1 of 2' && $n[0]['status'] === 'warning');

    expect(Project::query()->find($kept->id))->not->toBeNull()
        ->and(Project::query()->find($gone->id))->toBeNull();
});

it('keeps the purge from running on a selection holding the halted project', function () {
    $halted = Project::factory()->create(['name' => 'Halted', 'status' => 'active']);
    $other = Project::factory()->create(['name' => 'Other', 'status' => 'active']);

    $this->from('/oriel-call-route')->post('/oriel-call-route/'.Page::CALL_SEGMENT.'/purge?bulk=1', ['mode' => 'explicit', 'records' => [(string) $halted->id, (string) $other->id]])
        ->assertRedirect('/oriel-call-route')
        ->assertSessionHas('oriel::notifications', fn (array $n): bool => $n[0]['title'] === 'A halted project cannot be purged');

    expect($other->fresh()->status)->toBe('active');

    $this->from('/oriel-call-route')->post('/oriel-call-route/'.Page::CALL_SEGMENT.'/purge?bulk=1', ['mode' => 'explicit', 'records' => [(string) $other->id]])->assertRedirect();

    expect($other->fresh()->status)->toBe('purged');
});

/** Check reference's call: the page form's state rides it, as every routed action of a page form posts it (ADR-0172). */
function checkReferenceCall(string $reference): TestResponse
{
    return test()->from('/oriel-call-route')->post('/oriel-call-route/'.Page::CALL_SEGMENT.'/check-reference', ['_oriel_reactive' => [
        'form' => '/oriel-call-route',
        'state' => ['code' => '', 'note' => '', 'reference' => $reference],
    ]]);
}

it('draws Check reference in its section\'s header on the page\'s call route, posting the form\'s state', function () {
    $sections = [];
    $walk = function (array $node) use (&$walk, &$sections): void {
        if (($node['type'] ?? null) === 'section') {
            $sections[$node['props']['heading'] ?? ''] = $node;
        }

        foreach ([...($node['children'] ?? []), ...array_merge(...array_values($node['slots'] ?? []))] as $child) {
            $walk($child);
        }
    };
    $walk(shopProps('/oriel-call-route')['envelope']['schema']);

    expect($sections['Reference']['slots']['after-header'][0]['props'] ?? null)->toMatchArray(['label' => 'Check reference', 'action' => '/oriel-call-route/_oriel/call/check-reference', 'postsState' => true]);
});

it('runs Check reference\'s closure with the reference it reads through $get', function () {
    checkReferenceCall('ORI-42')
        ->assertRedirect('/oriel-call-route')
        ->assertSessionHas('oriel::notifications', fn (array $n): bool => $n[0]['title'] === 'Reference ORI-42 is free');
});

it('answers 404 and runs nothing when $get hides Check reference for a blank reference', function () {
    checkReferenceCall('')->assertNotFound()->assertSessionMissing('oriel::notifications');
});

it('draws Name report\'s modal with its second field asking for the focus, and names the report from what was typed', function () {
    $schema = json_decode((string) json_encode(shopProps('/oriel-call-route')['envelope']['schema']), true);
    $find = function (array $node) use (&$find): ?array {
        if (($node['key'] ?? null) === 'name-report') {
            return $node;
        }

        foreach ([...($node['children'] ?? []), ...array_merge(...array_values($node['slots'] ?? []))] as $child) {
            if (($found = $find($child)) !== null) {
                return $found;
            }
        }

        return null;
    };
    $report = $find($schema);

    expect($report['props']['action'])->toBe('/oriel-call-route/_oriel/call/name-report')
        ->and(array_column($report['children'], 'props'))->toBe([
            ['name' => 'title', 'label' => 'Title', 'required' => true],
            ['name' => 'owner', 'label' => 'Owner', 'autofocus' => true],
        ]);

    $this->from('/oriel-call-route')->post('/oriel-call-route/'.Page::CALL_SEGMENT.'/name-report', ['title' => 'Q3 review', 'owner' => 'Ada'])
        ->assertRedirect('/oriel-call-route')
        ->assertSessionHas('oriel::notifications', fn (array $n): bool => $n[0]['title'] === 'Report named Q3 review');
});

it('builds Details\' modal per row from its record, each row showing its own name and status', function () {
    $apollo = Project::factory()->create(['name' => 'Apollo', 'status' => 'active']);
    $borealis = Project::factory()->create(['name' => 'Borealis', 'status' => 'paused']);

    $mount = fn (Project $project): array => collect(test()->post('/oriel-call-route/'.Page::REACTIVE_SEGMENT, [
        Page::REACTIVE_KEY => ['state' => [], 'updated' => null, 'action' => 'details', Page::REACTIVE_RECORD_KEY => (string) $project->id, Page::REACTIVE_OPENING_KEY => [], Page::REACTIVE_MOUNTING_KEY => true],
    ], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP))->toArray();

    expect(json_encode($mount($apollo)))->toContain('"Apollo"')->toContain('"active"')->not->toContain('Borealis')
        ->and(json_encode($mount($borealis)))->toContain('"Borealis"')->toContain('"paused"')->not->toContain('Apollo');
});

it('submits the field actions form to its own route, refusing a blank reference and saying which it saved', function () {
    $this->from('/oriel-call-route')->post('/oriel-call-route', ['code' => '', 'note' => '', 'reference' => ''])
        ->assertRedirect('/oriel-call-route')
        ->assertInvalid('reference')
        ->assertSessionMissing('oriel::notifications');

    $this->from('/oriel-call-route')->post('/oriel-call-route', ['code' => 'A1', 'note' => 'stamped', 'reference' => 'ORI-8'])
        ->assertRedirect('/oriel-call-route')
        ->assertValid()
        ->assertSessionHas('oriel::notifications', fn (array $n): bool => $n[0]['title'] === 'Reference ORI-8 saved');
});

it('answers the live Reference field precognitively, running nothing', function () {
    $schema = shopProps('/oriel-call-route')['envelope']['schema'];

    expect(findFirstNodeNamed($schema, 'text-input', 'reference')['props']['live'] ?? null)->toBeTrue()
        ->and(findFirstNodeOfType($schema, 'form')['props']['action'] ?? null)->toBe('/oriel-call-route');

    $this->postJson('/oriel-call-route', ['reference' => ''], ['Precognition' => 'true', 'Precognition-Validate-Only' => 'reference'])
        ->assertStatus(422)
        ->assertInvalid('reference');

    $this->postJson('/oriel-call-route', ['reference' => 'ORI-8'], ['Precognition' => 'true', 'Precognition-Validate-Only' => 'reference'])
        ->assertNoContent()
        ->assertHeader('Precognition-Success', 'true')
        ->assertSessionMissing('oriel::notifications');
});

it('refuses the form post without a CSRF token once the middleware is really running, and takes it with one', function () {
    $enforce = fn () => app()->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    });

    $enforce();
    $this->post('/oriel-call-route', ['reference' => 'ORI-8'])->assertStatus(419);

    $enforce();
    $this->startSession();
    $encrypter = app('encrypter');
    $this->withHeader('X-XSRF-TOKEN', $encrypter->encrypt(CookieValuePrefix::create('XSRF-TOKEN', $encrypter->getKey()).session()->token(), false))
        ->post('/oriel-call-route', ['reference' => 'ORI-8'])
        ->assertRedirect()
        ->assertSessionHas('oriel::notifications');
});
