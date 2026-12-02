<?php

use App\Models\Project;
use App\Models\User;
use App\Resources\RelationManagers\OwnedProjectsRelationManager;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use Oriel\Oriel\Notifications\Notification;

/**
 * The soft-delete family on a relation manager, over the one playground manager whose related
 * model soft deletes: a user's owned projects. Every write route gets the CSRF pair under the
 * real middleware, a 404 for another owner's trashed project and a missing one, a 422 for a
 * forged selection, and a policy that refuses the ability, each negative beside the positive
 * control that proves the request can land.
 *
 * Helpers carry an owned prefix because Pest loads test files independently.
 */
class OwnedProjectsPolicy
{
    /** @var list<string> */
    public static array $denied = [];

    /** @var list<array{string, string}> */
    public static array $asked = [];

    private function ask(string $ability, mixed $subject): bool
    {
        self::$asked[] = [$ability, is_object($subject) ? $subject::class.'#'.$subject->getKey() : (string) $subject];

        return ! in_array($ability, self::$denied, true);
    }

    public function restore(?User $viewer, Project $project): bool
    {
        return $this->ask('restore', $project);
    }

    public function forceDelete(?User $viewer, Project $project): bool
    {
        return $this->ask('forceDelete', $project);
    }

    public function restoreAny(?User $viewer): bool
    {
        return $this->ask('restoreAny', Project::class);
    }

    public function forceDeleteAny(?User $viewer): bool
    {
        return $this->ask('forceDeleteAny', Project::class);
    }
}

class OwnedUsersPolicy
{
    public static bool $allowUpdate = true;

    public function update(?User $viewer, User $record): bool
    {
        return self::$allowUpdate;
    }
}

beforeEach(function (): void {
    OwnedProjectsPolicy::$denied = [];
    OwnedProjectsPolicy::$asked = [];
    OwnedUsersPolicy::$allowUpdate = true;
});

/** @return array{owner: User, other: User, mine: Project, mineTwo: Project, theirs: Project, live: Project} */
function ownedSeed(): array
{
    $owner = User::factory()->create();
    $other = User::factory()->create();

    $trashed = static function (User $user, string $name): Project {
        $project = Project::factory()->create(['name' => $name, 'owner_id' => $user->id]);
        $project->delete();

        return $project;
    };

    return [
        'owner' => $owner,
        'other' => $other,
        'mine' => $trashed($owner, 'Mine trashed'),
        'mineTwo' => $trashed($owner, 'Mine trashed two'),
        'theirs' => $trashed($other, 'Theirs trashed'),
        'live' => Project::factory()->create(['name' => 'Mine live', 'owner_id' => $owner->id]),
    ];
}

function ownedTrashed(Project $project): bool
{
    return Project::withTrashed()->find($project->id)?->trashed() === true;
}

function ownedGone(Project $project): bool
{
    return Project::withTrashed()->find($project->id) === null;
}

/**
 * The four routes: how a request is sent, the ability it asks, and when its write has landed.
 *
 * @return array<string, array{string, string, string, Closure}>
 */
function ownedRoutes(): array
{
    return [
        'restore' => ['put', 'restore', 'restore', fn (Project $p): bool => ! ownedTrashed($p) && ! ownedGone($p)],
        'forceDelete' => ['delete', 'force', 'forceDelete', fn (Project $p): bool => ownedGone($p)],
        'bulkRestore' => ['put', 'bulk-restore', 'restoreAny', fn (Project $p): bool => ! ownedTrashed($p) && ! ownedGone($p)],
        'bulkForceDelete' => ['delete', 'bulk-force-delete', 'forceDeleteAny', fn (Project $p): bool => ownedGone($p)],
    ];
}

const OWNED_BULK = ['bulkRestore', 'bulkForceDelete'];
const OWNED_SINGLE = ['restore', 'forceDelete'];
const OWNED_STATE = '?owned-projects[filter][trashed][value]=0';

/** The request for one of the four routes, bulk ones carrying the selection envelope. */
function ownedSend(string $route, User $owner, Project ...$projects): TestResponse
{
    [$verb, $suffix] = ownedRoutes()[$route];
    $base = "/oriel-users/{$owner->id}/owned-projects/";

    if (in_array($route, OWNED_BULK, true)) {
        return test()->{$verb.'Json'}($base.$suffix.OWNED_STATE, ['mode' => 'explicit', 'records' => array_map(fn (Project $p): string => (string) $p->id, $projects)]);
    }

    return test()->{$verb.'Json'}($base.$projects[0]->id.'/'.$suffix);
}

function ownedEnforceCsrf(): void
{
    app()->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    });
}

function ownedWithToken(): void
{
    test()->startSession();

    $encrypter = app('encrypter');

    test()->withHeader('X-XSRF-TOKEN', $encrypter->encrypt(CookieValuePrefix::create('XSRF-TOKEN', $encrypter->getKey()).session()->token(), false));
}

function ownedPolicies(): void
{
    Gate::policy(Project::class, OwnedProjectsPolicy::class);
    Gate::policy(User::class, OwnedUsersPolicy::class);
}

it('refuses each soft-delete write that carries no CSRF token once the middleware is really running, and accepts the token', function (string $route): void {
    ownedEnforceCsrf();
    $seed = ownedSeed();
    $landed = ownedRoutes()[$route][3];

    ownedSend($route, $seed['owner'], $seed['mine'])->assertStatus(419);
    expect(ownedTrashed($seed['mine']))->toBeTrue();

    ownedWithToken();
    ownedSend($route, $seed['owner'], $seed['mine'])->assertRedirect();
    expect($landed($seed['mine']))->toBeTrue();
})->with(array_merge(OWNED_SINGLE, OWNED_BULK));

it('answers 404 for another owner\'s trashed project and for one that does not exist, writing nothing', function (string $route): void {
    $seed = ownedSeed();
    $landed = ownedRoutes()[$route][3];

    if (in_array($route, OWNED_BULK, true)) {
        // A bulk claim cannot 404 a key: the foreign key simply resolves to nothing, beside the
        // owner's own key that lands.
        ownedSend($route, $seed['owner'], $seed['theirs'], $seed['mine'])->assertRedirect();
        expect(ownedTrashed($seed['theirs']))->toBeTrue()->and($landed($seed['mine']))->toBeTrue();

        return;
    }

    $foreign = ownedSend($route, $seed['owner'], $seed['theirs']);
    $missing = test()->{ownedRoutes()[$route][0].'Json'}("/oriel-users/{$seed['owner']->id}/owned-projects/999999/".ownedRoutes()[$route][1]);

    expect($foreign->status())->toBe(404)
        ->and($missing->status())->toBe(404)
        ->and($foreign->json('exception'))->toBe($missing->json('exception'))
        ->and(ownedTrashed($seed['theirs']))->toBeTrue();

    ownedSend($route, $seed['owner'], $seed['mine'])->assertRedirect();
    expect($landed($seed['mine']))->toBeTrue();
})->with(array_merge(OWNED_SINGLE, OWNED_BULK));

// The same, read the other way round: the other owner's route cannot reach this owner's row.

it('cannot restore or force delete a trashed project through the other owner\'s route', function (string $route): void {
    $seed = ownedSeed();
    $landed = ownedRoutes()[$route][3];

    ownedSend($route, $seed['other'], $seed['mine']);
    expect(ownedTrashed($seed['mine']))->toBeTrue();

    ownedSend($route, $seed['other'], $seed['theirs'])->assertRedirect();
    expect($landed($seed['theirs']))->toBeTrue()->and(ownedTrashed($seed['mine']))->toBeTrue();
})->with(array_merge(OWNED_SINGLE, OWNED_BULK));

it('answers 422 to a malformed bulk selection and writes nothing, beside a valid one', function (string $route): void {
    $seed = ownedSeed();
    [$verb, $suffix] = ownedRoutes()[$route];
    $url = "/oriel-users/{$seed['owner']->id}/owned-projects/{$suffix}".OWNED_STATE;

    test()->{$verb.'Json'}($url, ['mode' => 'explicit', 'records' => [[(string) $seed['mine']->id]]])->assertUnprocessable();
    test()->{$verb.'Json'}($url, ['mode' => 'explicit'])->assertUnprocessable();
    test()->{$verb.'Json'}($url, ['mode' => 'everything'])->assertUnprocessable();
    expect(ownedTrashed($seed['mine']))->toBeTrue();

    ownedSend($route, $seed['owner'], $seed['mine'])->assertRedirect();
    expect(ownedRoutes()[$route][3]($seed['mine']))->toBeTrue();
})->with(OWNED_BULK);

it('answers 404, not a write, to a forged related key shaped like a key on the single routes', function (string $route): void {
    $seed = ownedSeed();
    [$verb, $suffix] = ownedRoutes()[$route];

    test()->{$verb.'Json'}("/oriel-users/{$seed['owner']->id}/owned-projects/{$seed['mine']->id}%27%20OR%201=1/{$suffix}")->assertNotFound();
    test()->{$verb.'Json'}("/oriel-users/{$seed['owner']->id}/owned-projects/*/{$suffix}")->assertNotFound();
    expect(ownedTrashed($seed['mine']))->toBeTrue();

    ownedSend($route, $seed['owner'], $seed['mine'])->assertRedirect();
    expect(ownedRoutes()[$route][3]($seed['mine']))->toBeTrue();
})->with(OWNED_SINGLE);

it('asks the ability the route names and answers 403 with nothing written when it is refused', function (string $route): void {
    ownedPolicies();
    $seed = ownedSeed();
    [, , $ability, $landed] = ownedRoutes()[$route];
    OwnedProjectsPolicy::$denied = [$ability];

    ownedSend($route, $seed['owner'], $seed['mine'])->assertForbidden();
    expect(ownedTrashed($seed['mine']))->toBeTrue()
        ->and(array_column(OwnedProjectsPolicy::$asked, 0))->toContain($ability);

    OwnedProjectsPolicy::$denied = [];
    ownedSend($route, $seed['owner'], $seed['mine'])->assertRedirect();
    expect($landed($seed['mine']))->toBeTrue();
})->with(array_merge(OWNED_SINGLE, OWNED_BULK));

it('refuses every soft-delete write when the owner\'s own update is refused, whatever the project\'s policy says', function (string $route): void {
    ownedPolicies();
    $seed = ownedSeed();
    OwnedUsersPolicy::$allowUpdate = false;

    ownedSend($route, $seed['owner'], $seed['mine'])->assertForbidden();
    expect(ownedTrashed($seed['mine']))->toBeTrue()
        ->and(OwnedProjectsPolicy::$asked)->toBe([]);

    OwnedUsersPolicy::$allowUpdate = true;
    ownedSend($route, $seed['owner'], $seed['mine'])->assertRedirect();
    expect(ownedRoutes()[$route][3]($seed['mine']))->toBeTrue();
})->with(array_merge(OWNED_SINGLE, OWNED_BULK));

it('draws the manager page with the live project, the trashed ones behind the filter, and the actions', function (): void {
    $seed = ownedSeed();
    $rows = static function (string $url): array {
        $withheld = collect(shopProps($url)['envelope']['schema']['children'] ?? [])->firstWhere('type', 'table');

        // The lazy manager's table draws its rows once in view, from the follow-up naming it loaded.
        expect($withheld['props'])->toHaveKey('withheld', 'visible')->not->toHaveKey('rows');

        $table = collect(shopPartialProps($url, ['envelope'], [$withheld['props']['id']])['envelope']['schema']['children'] ?? [])->firstWhere('type', 'table');

        return array_column($table['props']['rows'] ?? [], 'name');
    };

    expect($rows("/oriel-owned-projects/{$seed['owner']->id}"))->toBe(['Mine live'])
        ->and($rows("/oriel-owned-projects/{$seed['owner']->id}?owned-projects[filter][trashed][value]=0"))->toEqualCanonicalizing(['Mine trashed', 'Mine trashed two']);
});

it('says what a bulk restore did, from the server\'s own count', function (): void {
    $seed = ownedSeed();

    ownedSend('bulkRestore', $seed['owner'], $seed['mine'], $seed['mineTwo'])->assertRedirect();

    expect(array_column(Notification::flashed(), 'title'))->toContain('Processed 2 records');
});

// A live project is not a candidate: the two permanent routes delete a trashed row and only
// that.

it('never force deletes a live project, single or bulk, explicit or select all, with the real CSRF check running', function (string $mode): void {
    ownedEnforceCsrf();
    $seed = ownedSeed();
    $owner = $seed['owner'];
    $base = "/oriel-users/{$owner->id}/owned-projects/";
    $state = '?owned-projects[filter][trashed][value]=1';
    ownedWithToken();

    if ($mode === 'single') {
        test()->deleteJson($base.$seed['live']->id.'/force')->assertNotFound();
    } else {
        $envelope = $mode === 'explicit'
            ? ['mode' => 'explicit', 'records' => [(string) $seed['live']->id, (string) $seed['mine']->id]]
            : ['mode' => 'all'];

        test()->deleteJson($base.'bulk-force-delete'.$state, $envelope)->assertRedirect();
    }

    expect(ownedGone($seed['live']))->toBeFalse()->and(ownedTrashed($seed['live']))->toBeFalse();

    // Positive control: the same route removes the owner's trashed project, the bulk ones in the
    // same request.
    if ($mode === 'single') {
        ownedWithToken();
        test()->deleteJson($base.$seed['mine']->id.'/force')->assertRedirect();
    }

    expect(ownedGone($seed['mine']))->toBeTrue()->and(ownedTrashed($seed['theirs']))->toBeTrue();
})->with(['single', 'explicit', 'all']);

it('restores nothing and says nothing for a live project', function (): void {
    $seed = ownedSeed();
    $fired = 0;
    Project::restored(function () use (&$fired): void {
        $fired++;
    });

    ownedSend('restore', $seed['owner'], $seed['live'])->assertNotFound();

    expect($fired)->toBe(0)->and(Notification::flashed())->toBe([]);

    ownedSend('restore', $seed['owner'], $seed['mine'])->assertRedirect();
    expect($fired)->toBe(1);
});

it('offers Restore and Force delete on a trashed row and Delete on a live one', function (): void {
    $seed = ownedSeed();
    $url = "/oriel-owned-projects/{$seed['owner']->id}?owned-projects[filter][trashed][value]=1";
    $withheld = collect(shopProps($url)['envelope']['schema']['children'] ?? [])->firstWhere('type', 'table');
    $table = collect(shopPartialProps($url, ['envelope'], [$withheld['props']['id']])['envelope']['schema']['children'] ?? [])->firstWhere('type', 'table');
    $offered = static function (string $name) use ($table): array {
        $row = collect($table['props']['rows'])->firstWhere('name', $name);

        return array_values(array_diff(array_column($table['props']['recordActions'], 'key'), $row['_hiddenActions'] ?? []));
    };

    expect(array_column(array_column($table['props']['recordActions'], 'props'), 'label'))->toBe(['Delete', 'Restore', 'Force delete'])
        ->and($offered('Mine trashed'))->toBe(['restore', 'forceDelete'])
        ->and($offered('Mine live'))->toBe(['delete']);
});

it('force deletes a trashed project through its row action, only that one, and says so', function (): void {
    $seed = ownedSeed();

    ownedSend('forceDelete', $seed['owner'], $seed['mine'])->assertRedirect();

    expect(ownedGone($seed['mine']))->toBeTrue()
        ->and(ownedTrashed($seed['mineTwo']))->toBeTrue()
        ->and(Notification::flashed())->toHaveCount(1)
        ->and(Notification::flashed()[0])->toMatchArray(['title' => 'Deleted permanently', 'status' => 'success']);
});

it('force deletes the selection through the bulk action, only the selection, and says how many', function (): void {
    $seed = ownedSeed();

    ownedSend('bulkForceDelete', $seed['owner'], $seed['mine'], $seed['mineTwo'])->assertRedirect();

    expect(ownedGone($seed['mine']))->toBeTrue()
        ->and(ownedGone($seed['mineTwo']))->toBeTrue()
        ->and(ownedTrashed($seed['theirs']))->toBeTrue()
        ->and(ownedGone($seed['live']))->toBeFalse()
        ->and(Notification::flashed())->toHaveCount(1)
        ->and(Notification::flashed()[0])->toMatchArray(['title' => 'Processed 2 records', 'status' => 'success']);
});

it('draws no row action on a read only manager, and the write set on the editable one', function (): void {
    $owner = User::factory()->create();
    $labels = fn (bool $readOnly): array => array_map(
        fn (array $action): string => $action['props']['label'],
        OwnedProjectsRelationManager::getTable($owner, readOnly: $readOnly)->toNode()['props']['recordActions'] ?? [],
    );

    expect($labels(false))->toBe(['Delete', 'Restore', 'Force delete'])
        ->and($labels(true))->toBe([]);
});
