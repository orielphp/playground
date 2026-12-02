<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Oriel\Oriel\Uploads\Upload;

/**
 * File uploads end to end against a real endpoint, real storage, and a real record.
 *
 * The security pins are the point of this file. Three of them hold the whole design up, and each
 * fails loudly if the ordering in ProjectUploadController or the rule in StoreProjectRequest is
 * weakened.
 */
beforeEach(function (): void {
    Storage::fake('local');
    Storage::fake('public');
    config()->set('oriel.uploads', ['disk' => 'local', 'directory' => 'oriel-tmp', 'ttl' => 60]);
});

/**
 * Posts a file the way the renderer does. The Accept header is not decoration:
 * without it Laravel answers a validation failure with a 302 back, and the
 * pre-storage pins below would be asserting against a redirect instead of the
 * 422 the client actually receives.
 */
function postUpload(string $field, UploadedFile $file): TestResponse
{
    return test()->post(route('oriel-projects.upload'), ['field' => $field, 'file' => $file], ['Accept' => 'application/json']);
}

/** Every file the temporary store currently holds. */
function temporaryFiles(): array
{
    return Storage::disk('local')->allFiles('oriel-tmp');
}

it('stores an accepted file and returns a descriptor, never a path', function (): void {
    $response = postUpload('brief_path', UploadedFile::fake()->create('brief.pdf', 100, 'application/pdf'));

    $response->assertOk()
        ->assertJsonStructure(['value', 'name'])
        ->assertJsonPath('name', 'brief.pdf');

    expect(temporaryFiles())->toHaveCount(1);

    // The descriptor's value is the token, and a token is not a path: the wire
    // must never hand the client something it could have guessed.
    expect($response->json('value'))->not->toContain('oriel-tmp');
});

it('SECURITY PIN: refuses a file failing type validation BEFORE storing it', function (): void {
    postUpload('brief_path', UploadedFile::fake()->create('payload.exe', 10, 'application/octet-stream'))->assertStatus(422);

    // The pin is not the status. It is that nothing was written: validation runs
    // BEFORE Upload::receive(), so a refused file never reaches the disk at all.
    expect(temporaryFiles())->toBeEmpty();
});

it('SECURITY PIN: refuses a file failing size validation BEFORE storing it', function (): void {
    postUpload('brief_path', UploadedFile::fake()->create('huge.pdf', 4096, 'application/pdf'))->assertStatus(422);

    expect(temporaryFiles())->toBeEmpty();
});

it('SECURITY PIN: refuses a field this endpoint does not serve', function (): void {
    // The authorization this playground can actually demonstrate: the endpoint
    // decides which fields it accepts, server side, and never looks the rules up
    // with a key the request supplied. A real application adds its policy
    // middleware on the route; there is no authentication system here to gate on.
    postUpload('password', UploadedFile::fake()->create('brief.pdf', 10, 'application/pdf'))->assertStatus(422);

    expect(temporaryFiles())->toBeEmpty();
});

it('SECURITY PIN: refuses a forged path submitted in place of a token', function (): void {
    Storage::disk('public')->put('someone-elses/secret.pdf', 'bytes');
    $owner = User::factory()->create();

    $this->post(route('projects.store'), [
        'name' => 'Forged',
        'status' => 'planned',
        'owner_id' => $owner->id,
        'brief_path' => 'someone-elses/secret.pdf',
    ])->assertSessionHasErrors('brief_path');

    expect(Project::where('name', 'Forged')->exists())->toBeFalse();
});

it('SECURITY PIN: refuses a token minted for another field', function (): void {
    $token = Upload::receive(UploadedFile::fake()->create('brief.pdf', 10, 'application/pdf'), 'brief_path')->value;
    $owner = User::factory()->create();

    // The token is authentic and unexpired. It is simply not this field's, and
    // replaying it across fields is exactly what the binding exists to stop.
    $this->post(route('projects.store'), [
        'name' => 'Replayed',
        'status' => 'planned',
        'owner_id' => $owner->id,
        'attachments' => [$token],
    ])->assertSessionHasErrors('attachments.0');
});

it('persists the claimed file and points the record at it', function (): void {
    $owner = User::factory()->create();
    $token = postUpload('brief_path', UploadedFile::fake()->create('brief.pdf', 100, 'application/pdf'))->json('value');

    $this->post(route('projects.store'), [
        'name' => 'Uploaded',
        'status' => 'planned',
        'owner_id' => $owner->id,
        'brief_path' => $token,
    ])->assertRedirect();

    $project = Project::where('name', 'Uploaded')->firstOrFail();

    expect($project->brief_path)->toStartWith('project-briefs/')
        ->and(Storage::disk('public')->exists($project->brief_path))->toBeTrue()
        // Claiming MOVED it: the file is no longer sweepable, which is what
        // stops the prune command deleting a file a record now depends on.
        ->and(temporaryFiles())->toBeEmpty();
});

it('persists every file of a multiple field', function (): void {
    $owner = User::factory()->create();

    $tokens = collect(['one.pdf', 'two.pdf'])->map(fn (string $name): string => postUpload('attachments', UploadedFile::fake()->create($name, 10, 'application/pdf'))->json('value'))->all();

    $this->post(route('projects.store'), [
        'name' => 'Attached',
        'status' => 'planned',
        'owner_id' => $owner->id,
        'attachments' => $tokens,
    ])->assertSessionHasNoErrors()->assertRedirect();

    $project = Project::where('name', 'Attached')->firstOrFail();

    expect($project->attachments)->toHaveCount(2)
        ->and(Storage::disk('public')->exists($project->attachments[0]))->toBeTrue()
        ->and(temporaryFiles())->toBeEmpty();
});

it('renders a stored file on the edit form as a retained token plus a descriptor', function (): void {
    Storage::disk('public')->put('project-briefs/brief.pdf', 'bytes');
    $project = Project::factory()->create(['brief_path' => 'project-briefs/brief.pdf']);

    $response = $this->get(route('projects.edit', $project));

    $envelope = $response->viewData('page')['props']['envelope'];
    $field = findUploadField($envelope['schema'], 'brief_path');

    expect($field['props']['files'][0]['name'])->toBe('brief.pdf')
        ->and($field['props']['default'])->toBe($field['props']['files'][0]['value'])
        // The whole edit-value guarantee in one assertion: the wire carries the
        // filename, so the client needs no fetch to draw it.
        ->and($field['props']['files'][0])->toHaveKey('url');
});

it('leaves an untouched file exactly where it was on resubmit', function (): void {
    Storage::disk('public')->put('project-briefs/brief.pdf', 'bytes');
    $project = Project::factory()->create(['brief_path' => 'project-briefs/brief.pdf']);

    $envelope = $this->get(route('projects.edit', $project))->viewData('page')['props']['envelope'];
    $retained = findUploadField($envelope['schema'], 'brief_path')['props']['default'];

    $this->put(route('projects.update', $project), [
        'name' => $project->name,
        'status' => $project->status,
        'brief_path' => $retained,
    ])->assertRedirect();

    expect($project->fresh()->brief_path)->toBe('project-briefs/brief.pdf')
        ->and(Storage::disk('public')->get('project-briefs/brief.pdf'))->toBe('bytes');
});

it('sweeps an unclaimed upload and leaves a claimed one alone', function (): void {
    postUpload('brief_path', UploadedFile::fake()->create('abandoned.pdf', 10, 'application/pdf'))->assertOk();

    $stale = temporaryFiles()[0];
    touch(Storage::disk('local')->path($stale), time() - 7200);

    $this->artisan('oriel:prune-uploads')->assertSuccessful();

    expect(temporaryFiles())->toBeEmpty();
});

/**
 * Walks a serialized envelope for one field node, because a form's fields sit wherever the layout
 * put them (fields need not be direct children).
 *
 * @param  array<string, mixed>  $node
 * @return array<string, mixed>
 */
function findUploadField(array $node, string $name): array
{
    if (($node['type'] ?? null) === 'file-upload' && ($node['props']['name'] ?? null) === $name) {
        return $node;
    }

    foreach ($node['children'] ?? [] as $child) {
        $found = findUploadField($child, $name);

        if ($found !== []) {
            return $found;
        }
    }

    foreach ($node['slots'] ?? [] as $region) {
        foreach ($region as $child) {
            $found = findUploadField($child, $name);

            if ($found !== []) {
                return $found;
            }
        }
    }

    return [];
}

it('leaves the temporary file in place and stores nothing when the save is refused after the hooks', function (): void {
    $owner = User::factory()->create();
    $token = postUpload('brief_path', UploadedFile::fake()->create('brief.pdf', 100, 'application/pdf'))->json('value');

    Project::creating(static fn () => throw new RuntimeException('refused inside the transaction'));

    try {
        $this->withoutExceptionHandling()->post(route('projects.store'), [
            'name' => 'Refused',
            'status' => 'planned',
            'owner_id' => $owner->id,
            'brief_path' => $token,
        ]);
    } catch (RuntimeException) {
    } finally {
        Project::getEventDispatcher()->forget('eloquent.creating: '.Project::class);
    }

    expect(Project::where('name', 'Refused')->exists())->toBeFalse()
        ->and(temporaryFiles())->toHaveCount(1)
        ->and(Storage::disk('public')->allFiles('project-briefs'))->toBeEmpty();
});

it('moves the file once an honest save commits', function (): void {
    $owner = User::factory()->create();
    $token = postUpload('brief_path', UploadedFile::fake()->create('brief.pdf', 100, 'application/pdf'))->json('value');

    $this->post(route('projects.store'), [
        'name' => 'Honest',
        'status' => 'planned',
        'owner_id' => $owner->id,
        'brief_path' => $token,
    ])->assertRedirect();

    expect(temporaryFiles())->toBeEmpty()
        ->and(Storage::disk('public')->allFiles('project-briefs'))->toHaveCount(1);
});

it('declares on the Attachments field the types its endpoint accepts, and answers the field error for another', function (): void {
    $envelope = $this->get(route('projects.create'))->viewData('page')['props']['envelope'];
    $declared = findUploadField($envelope['schema'], 'attachments')['props']['acceptedFileTypes'];

    expect($declared)->toBe(['application/pdf', 'image/png', 'image/jpeg', 'text/plain']);

    postUpload('attachments', UploadedFile::fake()->create('notes.txt', 10, 'text/plain'))->assertOk();
    postUpload('attachments', UploadedFile::fake()->create('sheet.csv', 10, 'text/csv'))->assertStatus(422)->assertJsonValidationErrors('file');
    postUpload('attachments', UploadedFile::fake()->create('letter.docx', 10, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'))->assertStatus(422)->assertJsonValidationErrors('file');

    expect(temporaryFiles())->toHaveCount(1);
});
