<?php

use App\Models\Label;
use App\Models\Project;
use App\Models\User;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Creating a label from the project page writes the label's own name to the label and the
 * `note` to the pivot row of its attachment, the split v5's CreateAction makes on a
 * BelongsToMany manager. Label's `$fillable` is `['name']`, so without the split the note would
 * be dropped silently by mass assignment, with no error to say so.
 *
 * Helpers carry a labelcreate prefix because Pest loads test files independently.
 */
class LabelCreatePolicy
{
    public static bool $allowCreate = true;

    public function create(?User $viewer): bool
    {
        return self::$allowCreate;
    }
}

class LabelCreateProjectPolicy
{
    public static bool $allowUpdate = true;

    public function update(?User $viewer, Project $project): bool
    {
        return self::$allowUpdate;
    }
}

beforeEach(function (): void {
    LabelCreatePolicy::$allowCreate = true;
    LabelCreateProjectPolicy::$allowUpdate = true;
});

function labelcreateEnforceCsrf(): void
{
    app()->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    });
}

function labelcreateWithToken(): void
{
    test()->startSession();

    $encrypter = app('encrypter');

    test()->withHeader('X-XSRF-TOKEN', $encrypter->encrypt(CookieValuePrefix::create('XSRF-TOKEN', $encrypter->getKey()).session()->token(), false));
}

/** @return array<string, mixed>|null */
function labelcreatePivot(): ?array
{
    $row = DB::table('labelables')->first();

    return $row === null ? null : (array) $row;
}

it('writes the note to the pivot row and the name to the label', function (): void {
    $project = Project::factory()->create();

    $this->post("/oriel-projects/{$project->id}/labels", ['name' => 'Needs review', 'note' => 'Flagged by QA'])->assertRedirect();

    $label = Label::firstWhere('name', 'Needs review');

    expect($label)->not->toBeNull()
        ->and(labelcreatePivot())->toMatchArray(['label_id' => $label->id, 'labelable_id' => $project->id, 'note' => 'Flagged by QA'])
        ->and($project->labels()->first()->pivot->note)->toBe('Flagged by QA');
});

it('creates a label with no note and leaves the pivot note null', function (): void {
    $project = Project::factory()->create();

    $this->post("/oriel-projects/{$project->id}/labels", ['name' => 'Plain'])->assertRedirect();

    expect(labelcreatePivot()['note'])->toBeNull()->and(Label::count())->toBe(1);
});

it('refuses the create without a CSRF token once the middleware is really running, and accepts it with one', function (): void {
    labelcreateEnforceCsrf();
    $project = Project::factory()->create();

    $this->postJson("/oriel-projects/{$project->id}/labels", ['name' => 'Tokenless', 'note' => 'n'])->assertStatus(419);
    expect(Label::count())->toBe(0)->and(DB::table('labelables')->count())->toBe(0);

    labelcreateWithToken();
    $this->postJson("/oriel-projects/{$project->id}/labels", ['name' => 'Tokened', 'note' => 'n'])->assertRedirect();
    expect(labelcreatePivot()['note'])->toBe('n');
});

it('answers 404 under a project that does not exist, writing no label, beside the project that does', function (): void {
    $project = Project::factory()->create();

    $this->postJson('/oriel-projects/999999/labels', ['name' => 'Orphan', 'note' => 'n'])->assertNotFound();
    expect(Label::count())->toBe(0);

    $this->postJson("/oriel-projects/{$project->id}/labels", ['name' => 'Kept', 'note' => 'n'])->assertRedirect();
    expect(labelcreatePivot()['labelable_id'])->toBe($project->id);
});

it('answers 422 to a refused field and writes nothing, beside a valid create', function (array $payload, string $field): void {
    Label::create(['name' => 'Taken']);
    $project = Project::factory()->create();

    $this->postJson("/oriel-projects/{$project->id}/labels", $payload)->assertUnprocessable()->assertJsonValidationErrors([$field]);
    expect(Label::count())->toBe(1)->and(DB::table('labelables')->count())->toBe(0);

    $this->postJson("/oriel-projects/{$project->id}/labels", ['name' => 'Fresh', 'note' => 'ok'])->assertRedirect();
    expect(Label::count())->toBe(2)->and(labelcreatePivot()['note'])->toBe('ok');
})->with([
    'a name already taken' => [['name' => 'Taken', 'note' => 'n'], 'name'],
    'no name' => [['note' => 'n'], 'name'],
    'a note past its ceiling' => [['name' => 'Long note', 'note' => str_repeat('x', 61)], 'note'],
]);

it('does not let a forged pivot key reparent the attachment or pick the label key', function (): void {
    $project = Project::factory()->create();
    $other = Project::factory()->create();

    $this->postJson("/oriel-projects/{$project->id}/labels", ['name' => 'Forged', 'note' => 'n', 'labelable_id' => $other->id, 'label_id' => 99, 'id' => 99])->assertRedirect();

    $label = Label::firstWhere('name', 'Forged');

    expect(labelcreatePivot())->toMatchArray(['labelable_id' => $project->id, 'label_id' => $label->id])
        ->and($label->id)->not->toBe(99);
});

it('asks the create ability before writing, and the project\'s own update before that', function (): void {
    Gate::policy(Label::class, LabelCreatePolicy::class);
    Gate::policy(Project::class, LabelCreateProjectPolicy::class);
    $project = Project::factory()->create();

    LabelCreatePolicy::$allowCreate = false;
    $this->postJson("/oriel-projects/{$project->id}/labels", ['name' => 'Denied', 'note' => 'n'])->assertForbidden();
    expect(Label::count())->toBe(0)->and(DB::table('labelables')->count())->toBe(0);

    LabelCreatePolicy::$allowCreate = true;
    LabelCreateProjectPolicy::$allowUpdate = false;
    $this->postJson("/oriel-projects/{$project->id}/labels", ['name' => 'Denied owner', 'note' => 'n'])->assertForbidden();
    expect(Label::count())->toBe(0);

    LabelCreateProjectPolicy::$allowUpdate = true;
    $this->postJson("/oriel-projects/{$project->id}/labels", ['name' => 'Allowed', 'note' => 'n'])->assertRedirect();
    expect(labelcreatePivot()['note'])->toBe('n');
});
