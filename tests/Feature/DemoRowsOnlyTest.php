<?php

use App\Models\Project;
use App\Models\User;
use App\Pages\OrielTeamMembershipPage;
use App\Resources\UserResource;
use Database\Seeders\DemoUserSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

// Decision D1 "Demo rows only" (code review P2-01, P2-02, P2-03 and VP-01): the open users demos write and list the seeded demo people, never an account that can sign in, which neither signs in nor resets a password as a demo person.

/** @return array{0: User, 1: User} A demo person and an account that can sign in. */
function demoAndAccount(): array
{
    return [
        User::factory()->create(['name' => 'Demo Person', 'email' => 'person@example.com', 'role' => 'member']),
        User::factory()->account()->create(['name' => 'Real Reader', 'email' => 'reader@example.net', 'role' => 'member']),
    ];
}

it('lets a guest edit a demo person but answers 403 for an account that can sign in, changing nothing', function () {
    [$person, $account] = demoAndAccount();
    $edit = ['name' => 'Taken Over', 'email' => 'attacker@example.org', 'role' => 'admin'];

    $this->put("/oriel-users/{$person->id}", $edit)->assertRedirect();
    $this->put("/oriel-users/{$account->id}", [...$edit, 'email' => 'attacker2@example.org'])->assertForbidden();

    expect($person->fresh()->email)->toBe('attacker@example.org')
        ->and($account->fresh()->only(['name', 'email', 'role']))->toBe(['name' => 'Real Reader', 'email' => 'reader@example.net', 'role' => 'member']);
});

it('answers 403 when a signed in reader writes another account, and lets them write their own', function () {
    [, $account] = demoAndAccount();
    $other = User::factory()->account()->create(['email' => 'other@example.net']);
    $this->actingAs($account);

    $this->put("/oriel-users/{$other->id}", ['name' => 'Renamed', 'email' => 'other@example.net', 'role' => 'admin'])->assertForbidden();
    $this->put("/oriel-users/{$account->id}", ['name' => 'Renamed', 'email' => 'reader@example.net', 'role' => 'member'])->assertRedirect();

    expect($other->fresh()->name)->not->toBe('Renamed')
        ->and($account->fresh()->name)->toBe('Renamed');
});

it('answers 403 on every open read and write naming an account that can sign in', function (string $method, string $url, array $body) {
    [, $account] = demoAndAccount();

    $this->json($method, str_replace('{id}', (string) $account->id, $url), $body)->assertForbidden();

    expect($account->fresh()->only(['name', 'email']))->toBe(['name' => 'Real Reader', 'email' => 'reader@example.net']);
})->with([
    'users prefill' => ['get', '/oriel-users/{id}', []],
    'users remind' => ['post', '/oriel-users/{id}/remind', []],
    'users deactivate' => ['post', '/oriel-users/{id}/deactivate', []],
    'owner read' => ['get', '/oriel-projects-owners/{id}', []],
    'owner write' => ['post', '/oriel-projects-owners/{id}', ['name' => 'Taken Over', 'email' => 'attacker@example.org']],
]);

it('draws no detail page for an account that can sign in', function () {
    [$person, $account] = demoAndAccount();

    $this->get("/oriel-users/{$person->id}")->assertOk();
    $this->get("/oriel-users/{$account->id}")->assertForbidden();
});

it('changes no role of an account that can sign in under a bulk change of every row', function () {
    [$person, $account] = demoAndAccount();

    $this->post('/oriel-users/bulk-change-role', ['role' => 'admin', 'mode' => 'all'])->assertRedirect();
    $this->post('/oriel-users/bulk-change-role', ['role' => 'admin', 'mode' => 'explicit', 'records' => [(string) $account->id]])->assertRedirect();

    expect($person->fresh()->role)->toBe('admin')
        ->and($account->fresh()->role)->toBe('member');
});

it('answers a field error, not a 500, for an email another row holds (VP-01)', function () {
    [$person, $account] = demoAndAccount();

    $this->from('/oriel-users')->put("/oriel-users/{$person->id}", ['name' => 'Demo Person', 'email' => 'reader@example.net', 'role' => 'member'])
        ->assertRedirect('/oriel-users')
        ->assertSessionHasErrors(['email']);
    $this->put("/oriel-users/{$person->id}", ['name' => 'Demo Person', 'email' => 'person@example.com', 'role' => 'member'])->assertSessionHasNoErrors();

    expect($person->fresh()->email)->toBe('person@example.com');
});

it('lists the demo people on the open users table and none of the accounts that can sign in', function () {
    demoAndAccount();

    $emails = array_column(usersTableProps()['rows'], 'email');

    expect($emails)->toContain('person@example.com')->not->toContain('reader@example.net');
});

it('lists no account email on the crew table, the reviewer cell or the collaborator picker', function () {
    demoAndAccount();
    $project = Project::factory()->create();

    $crew = json_encode(findFirstNodeOfType(shopProps('/oriel-table-regions')['envelope']['schema'], 'table'));
    $cells = json_encode(shopProps('/oriel-select-cells')['envelope']['schema']);
    $picker = $this->getJson("/oriel-projects/{$project->id}/collaborators/attachable?search=example")->assertOk()->getContent();

    expect($crew)->toContain('person@example.com')->not->toContain('reader@example.net')
        ->and($cells)->toContain('person@example.com')->not->toContain('reader@example.net')
        ->and($picker)->toContain('Demo Person')->not->toContain('Real Reader');
});

it('edits a demo person on the team membership page, never the first account', function () {
    User::factory()->account()->create();
    $person = User::factory()->create();

    expect(OrielTeamMembershipPage::member()?->is($person))->toBeTrue();
});

it('gives the reviewer a guest creates a random password and keeps it a demo person', function () {
    $project = Project::factory()->create();

    $this->post("/oriel-projects/{$project->id}/reviewers", ['name' => 'New Reviewer', 'email' => 'reviewer@example.org', '_oriel_option_token' => 'reviewer-token'])->assertRedirect();

    $reviewer = User::query()->where('email', 'reviewer@example.org')->sole();

    expect(Hash::check('password', $reviewer->password))->toBeFalse()
        ->and($reviewer->demo)->toBeTrue();
});

it('signs in an account and no demo person, and sends a demo person no reset link', function () {
    [$person, $account] = demoAndAccount();
    Notification::fake();

    $this->post('/login', ['email' => $person->email, 'password' => 'password']);
    $this->assertGuest();

    $this->post('/forgot-password', ['email' => $person->email]);
    Notification::assertNotSentTo($person, ResetPassword::class);

    $this->post('/forgot-password', ['email' => $account->email]);
    Notification::assertSentTo($account, ResetPassword::class);

    $this->post('/login', ['email' => $account->email, 'password' => 'password']);
    $this->assertAuthenticatedAs($account);
});

it('throttles the open writes at sixty a minute and leaves reads alone', function () {
    [$person] = demoAndAccount();

    foreach (range(1, 60) as $attempt) {
        $this->post("/oriel-users/{$person->id}/remind")->assertRedirect();
    }

    $this->post("/oriel-users/{$person->id}/remind")->assertTooManyRequests();
    $this->get('/oriel-users')->assertOk();
});

it('seeds the demo people as demo rows and the demo login as the one account, which signs in', function () {
    $this->seed([UserSeeder::class, DemoUserSeeder::class]);

    expect(User::query()->where('demo', false)->pluck('email')->all())->toBe([DemoUserSeeder::EMAIL])
        ->and(User::query()->where('demo', true)->count())->toBe(51);

    $this->post('/login', ['email' => DemoUserSeeder::EMAIL, 'password' => DemoUserSeeder::PASSWORD]);
    $this->assertAuthenticated();
});

// The pickers that list people by name search the demo people only, so an open page cannot probe
// which addresses real accounts hold, and the users navigation count counts the people it lists.
it('finds no account by email through the owner or the assignee pickers', function (string $url): void {
    User::factory()->account()->create(['name' => 'Real Reader', 'email' => 'reader-secret@example.test']);
    User::factory()->create(['name' => 'Demo Person', 'email' => 'person-demo@example.test']);

    $this->getJson($url.'reader-secret%40')->assertOk()->assertExactJson([]);
    $this->getJson($url.'Real')->assertOk()->assertExactJson([]);

    // The positive control: the same search finds a demo person by email.
    $this->getJson($url.'person-demo%40')->assertOk()->assertJsonCount(1)->assertJsonPath('0.label', 'Demo Person');
})->with([
    'owner' => ['/oriel-projects/options/owner_id?search='],
    'task assignee' => ['/oriel-tasks/options/assignable_id?type='.'App%5CModels%5CUser&search='],
    'locked task assignee' => ['/oriel-tasks-locked/options/assignable_id?type='.'App%5CModels%5CUser&search='],
]);

it('counts the demo people on the users navigation badge, not the accounts', function (): void {
    User::factory()->count(2)->create();
    User::factory()->account()->create();

    expect(UserResource::getNavigationBadge())->toBe('2');
});

it('reads the model of the accounts provider from config/auth.php', function (): void {
    config(['auth.providers.users.model' => Project::class]);

    expect(Auth::createUserProvider('users')->getModel())->toBe(Project::class);
});
