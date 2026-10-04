<?php

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Resources\ProjectResource;
use App\Resources\ProjectWorkItemResource;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;

/**
 * The nested resource over a project's tasks (ProjectWorkItemResource at
 * /oriel-projects/{project}/work-items): every read and write scoped to the project the route
 * names, the parent boundary answering before the child, each negative beside its positive
 * control. Helpers carry a wi prefix because Pest loads test files into one process.
 */
class WiProjectPolicy
{
    /** @var list<string> */
    public static array $denied = [];

    public function view(?User $viewer, Project $project): bool
    {
        return ! in_array('view', self::$denied, true);
    }

    public function update(?User $viewer, Project $project): bool
    {
        return ! in_array('update', self::$denied, true);
    }
}

class WiTaskPolicy
{
    /** @var list<string> */
    public static array $denied = [];

    public function delete(?User $viewer, Task $task): bool
    {
        return ! in_array('delete', self::$denied, true);
    }
}

beforeEach(function (): void {
    WiProjectPolicy::$denied = [];
    WiTaskPolicy::$denied = [];
});

/** @return array{a: Project, b: Project, a1: Task, a2: Task, a3: Task, b1: Task, b2: Task} */
function wiSeed(): array
{
    $a = Project::factory()->create(['name' => 'Apollo']);
    $b = Project::factory()->create(['name' => 'Zephyr']);
    $task = fn (Project $p, string $title): Task => Task::factory()->create(['project_id' => $p->id, 'title' => $title, 'done' => false, 'due_date' => null]);

    return [
        'a' => $a,
        'b' => $b,
        'a1' => $task($a, 'Item a'),
        'b1' => $task($b, 'Item b'),
        'a2' => $task($a, 'Item c'),
        'b2' => $task($b, 'Item d'),
        'a3' => $task($a, 'Item e'),
    ];
}

function wiUrl(Project|int $project, string $suffix = ''): string
{
    return '/oriel-projects/'.($project instanceof Project ? $project->id : $project).'/work-items'.$suffix;
}

function wiRead(string $url): TestResponse
{
    return test()->get($url);
}

/** @return array<string, mixed> */
function wiPropsOf(TestResponse $response): array
{
    return $response->viewData('page')['props'];
}

function wiProps(TestResponse $response): string
{
    return json_encode(wiPropsOf($response), JSON_THROW_ON_ERROR);
}

/** @param array<string, mixed> $node */
function wiFindNode(array $node, string $type): ?array
{
    if (($node['type'] ?? null) === $type) {
        return $node;
    }

    foreach ([...array_values($node['slots'] ?? []), $node['children'] ?? []] as $children) {
        foreach ($children as $child) {
            $found = wiFindNode($child, $type);

            if ($found !== null) {
                return $found;
            }
        }
    }

    return null;
}

function wiEnforceCsrf(): void
{
    app()->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    });
}

function wiWithToken(): void
{
    test()->startSession();

    $encrypter = app('encrypter');

    test()->withHeader('X-XSRF-TOKEN', $encrypter->encrypt(CookieValuePrefix::create('XSRF-TOKEN', $encrypter->getKey()).session()->token(), false));
}

it('lists only the parent\'s items and names the parent in the page', function (): void {
    $s = wiSeed();

    $props = wiProps(wiRead(wiUrl($s['a'])));

    expect($props)->toContain('Item a', 'Item c', 'Item e', 'Apollo')->not->toContain('Item b')->not->toContain('Item d');

    expect(wiProps(wiRead(wiUrl($s['b']))))->toContain('Item b', 'Item d')->not->toContain('Item a');
});

it('answers a child under the wrong parent 404 on edit page, update and destroy, and its own parent as the control', function (): void {
    $s = wiSeed();

    wiRead(wiUrl($s['b'], "/{$s['a1']->id}/edit"))->assertNotFound();
    $this->putJson(wiUrl($s['b'], "/{$s['a1']->id}"), ['title' => 'Hijacked'])->assertNotFound();
    $this->deleteJson(wiUrl($s['b'], "/{$s['a1']->id}"))->assertNotFound();

    expect(Task::find($s['a1']->id))->not->toBeNull()->and($s['a1']->fresh()->title)->toBe('Item a');

    wiRead(wiUrl($s['a'], "/{$s['a1']->id}/edit"))->assertOk();
    $this->putJson(wiUrl($s['a'], "/{$s['a1']->id}"), ['title' => 'Renamed'])->assertRedirect();
    $this->deleteJson(wiUrl($s['a'], "/{$s['a1']->id}"))->assertRedirect();

    expect(Task::find($s['a1']->id))->toBeNull();
});

it('answers a parent that does not exist 404 on every route', function (string $method, string $path, array $payload): void {
    $s = wiSeed();

    $this->json($method, wiUrl(999999, str_replace('{id}', (string) $s['a1']->id, $path)), $payload)->assertNotFound();
    expect(Task::count())->toBe(5);
})->with([
    'list' => ['GET', '', []],
    'create page' => ['GET', '/create', []],
    'store' => ['POST', '', ['title' => 'New one']],
    'edit page' => ['GET', '/{id}/edit', []],
    'update' => ['PUT', '/{id}', ['title' => 'Changed']],
    'destroy' => ['DELETE', '/{id}', []],
    'options' => ['GET', '/options/title', []],
]);

it('answers its own parent every route, the positive control', function (): void {
    $s = wiSeed();

    wiRead(wiUrl($s['a']))->assertOk();
    wiRead(wiUrl($s['a'], '/create'))->assertOk();
    wiRead(wiUrl($s['a'], "/{$s['a1']->id}"))->assertOk();
    $this->postJson(wiUrl($s['a']), ['title' => 'Brand new'])->assertRedirect();

    expect(Task::where('title', 'Brand new')->value('project_id'))->toBe($s['a']->id);
});

it('refuses 403 on reads when the parent policy denies both view and update, and on writes when only update is denied', function (): void {
    $s = wiSeed();
    Gate::policy(Project::class, WiProjectPolicy::class);
    Gate::policy(Task::class, WiTaskPolicy::class);
    $edit = wiUrl($s['a'], "/{$s['a1']->id}/edit");

    wiRead(wiUrl($s['a']))->assertOk();
    $this->putJson(wiUrl($s['a'], "/{$s['a1']->id}"), ['title' => 'Allowed'])->assertRedirect();

    WiProjectPolicy::$denied = ['view', 'update'];
    wiRead(wiUrl($s['a']))->assertForbidden();
    wiRead(wiUrl($s['a'], '/create'))->assertForbidden();
    wiRead($edit)->assertForbidden();

    WiProjectPolicy::$denied = ['update'];
    wiRead(wiUrl($s['a']))->assertOk();
    wiRead($edit)->assertOk();
    $this->postJson(wiUrl($s['a']), ['title' => 'Blocked'])->assertForbidden();
    $this->putJson(wiUrl($s['a'], "/{$s['a1']->id}"), ['title' => 'Blocked'])->assertForbidden();
    $this->deleteJson(wiUrl($s['a'], "/{$s['a1']->id}"))->assertForbidden();

    expect(Task::where('title', 'Blocked')->exists())->toBeFalse()->and(Task::find($s['a1']->id))->not->toBeNull();

    WiProjectPolicy::$denied = ['view'];
    wiRead(wiUrl($s['a']))->assertOk();
    $this->deleteJson(wiUrl($s['a'], "/{$s['a2']->id}"))->assertRedirect();
});

it('asks the child\'s own delete ability after the parent allows', function (): void {
    $s = wiSeed();
    Gate::policy(Project::class, WiProjectPolicy::class);
    Gate::policy(Task::class, WiTaskPolicy::class);

    WiTaskPolicy::$denied = ['delete'];
    $this->deleteJson(wiUrl($s['a'], "/{$s['a1']->id}"))->assertForbidden();
    expect(Task::find($s['a1']->id))->not->toBeNull();

    WiTaskPolicy::$denied = [];
    $this->deleteJson(wiUrl($s['a'], "/{$s['a1']->id}"))->assertRedirect();
    expect(Task::find($s['a1']->id))->toBeNull();
});

it('refuses each write that carries no CSRF token once the middleware is running, and accepts the token', function (string $route): void {
    wiEnforceCsrf();
    $s = wiSeed();
    $send = fn () => match ($route) {
        'store' => $this->postJson(wiUrl($s['a']), ['title' => 'Csrf made']),
        'update' => $this->putJson(wiUrl($s['a'], "/{$s['a1']->id}"), ['title' => 'Csrf renamed']),
        'destroy' => $this->deleteJson(wiUrl($s['a'], "/{$s['a1']->id}")),
    };

    $send()->assertStatus(419);
    expect(Task::where('title', 'Csrf made')->exists())->toBeFalse()
        ->and($s['a1']->fresh()?->title)->toBe('Item a');

    wiWithToken();
    $send()->assertRedirect();

    match ($route) {
        'store' => expect(Task::where('title', 'Csrf made')->exists())->toBeTrue(),
        'update' => expect($s['a1']->fresh()->title)->toBe('Csrf renamed'),
        'destroy' => expect(Task::find($s['a1']->id))->toBeNull(),
    };
})->with(['store', 'update', 'destroy']);

it('answers 422 on a payload with no title, writing nothing, and 302 on a valid one', function (): void {
    $s = wiSeed();

    $this->postJson(wiUrl($s['a']), ['due_date' => '2026-12-01'])->assertUnprocessable()->assertJsonValidationErrors('title');
    $this->putJson(wiUrl($s['a'], "/{$s['a1']->id}"), ['title' => ''])->assertUnprocessable()->assertJsonValidationErrors('title');

    expect(Task::count())->toBe(5)->and($s['a1']->fresh()->title)->toBe('Item a');

    $this->putJson(wiUrl($s['a'], "/{$s['a1']->id}"), ['title' => 'Valid title'])->assertRedirect();
});

it('keeps a record under the route\'s parent whatever project_id the body claims', function (): void {
    $s = wiSeed();

    $this->postJson(wiUrl($s['a']), ['title' => 'Forged create', 'project_id' => $s['b']->id])->assertRedirect();
    $this->putJson(wiUrl($s['a'], "/{$s['a1']->id}"), ['title' => 'Forged update', 'project_id' => $s['b']->id])->assertRedirect();

    expect(Task::where('title', 'Forged create')->value('project_id'))->toBe($s['a']->id)
        ->and($s['a1']->fresh()->project_id)->toBe($s['a']->id)
        ->and($s['a1']->fresh()->title)->toBe('Forged update');
});

it('takes record navigation neighbours only from the same parent', function (): void {
    $s = wiSeed();

    $nav = function (Task $task) use ($s): array {
        $schema = wiRead(wiUrl($s['a'], "/{$task->id}"))->assertOk()->viewData('page')['props']['envelope']['schema'];

        return wiFindNode($schema, 'record-navigation')['props'];
    };

    $middle = $nav($s['a2']);

    expect($middle['total'])->toBe(3)
        ->and($middle['position'])->toBe(2)
        ->and($middle['previousUrl'])->toContain(wiUrl($s['a'], "/{$s['a1']->id}"))
        ->and($middle['nextUrl'])->toContain(wiUrl($s['a'], "/{$s['a3']->id}"))
        ->and($middle['previousUrl'].$middle['nextUrl'])->not->toContain("/{$s['b1']->id}")->not->toContain("/{$s['b2']->id}");

    expect($nav($s['a1']))->not->toHaveKey('previousUrl')->and($nav($s['a3']))->not->toHaveKey('nextUrl');
});

it('is not in global search, while the parent project is', function (): void {
    wiSeed();
    Task::factory()->create(['project_id' => Project::first()->id, 'title' => 'Zebra needle']);
    Project::factory()->create(['name' => 'Zebra needle project', 'archived_at' => null]);

    $groups = collect($this->getJson('/oriel/search?search=Zebra')->assertOk()->json('groups'));

    expect($groups->pluck('label')->all())->toContain(ProjectResource::getPluralModelLabel())->not->toContain('Work items')->not->toContain('Tasks');
    expect(json_encode($groups))->not->toContain('work-items');
});

it('builds urls with the parent parameter', function (): void {
    $s = wiSeed();

    expect(ProjectWorkItemResource::getUrl('index', ['project' => $s['a']]))->toBe(wiUrl($s['a']));
});
