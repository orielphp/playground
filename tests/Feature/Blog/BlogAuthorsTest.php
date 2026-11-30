<?php

use App\Models\Blog\Author;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Oriel\Oriel\Exports\Jobs\ExportCompletion;
use Oriel\Oriel\Exports\Models\Export;

// The blog authors resource at the envelope layer: a manage records list drawn as layout columns,
// with the url actions per handle, the create and edit modals, and the export.

/** @return array<string, mixed> The authors table's props. */
function blogAuthorsTable(string $query = ''): array
{
    return findFirstNodeOfType(shopProps('/blog/authors'.$query)['envelope']['schema'], 'table')['props'];
}

it('draws each author as a split of two stacks from md, a name over its email beside the two handles, sorted by name', function () {
    Author::factory()->create(['name' => 'Zed Writer']);
    Author::factory()->create(['name' => 'Ada Writer', 'email' => 'ada@example.com', 'github_handle' => 'ada', 'twitter_handle' => null]);

    $table = blogAuthorsTable();
    $split = $table['layout'][0] ?? $table['columns'][0];

    expect(json_encode($split))->toContain('"from":"md"')
        ->and(array_column($table['rows'], 'name'))->toBe(['Ada Writer', 'Zed Writer'])
        // Each handle column carries its static icon, which the renderer leaves off a blank cell, as v5 draws nothing for a blank state.
        ->and($table['rows'][0])->toMatchArray(['email' => 'ada@example.com', 'github_handle' => 'ada', 'twitter_handle' => null])
        ->and($split['children'][1]['children'])->toBe([['key' => 'github_handle', 'label' => 'GitHub handle', 'icon' => 'github'], ['key' => 'twitter_handle', 'label' => 'Twitter handle', 'icon' => 'twitter']])
        ->and($table['sort'])->toBe(['column' => 'name', 'direction' => 'asc'])
        ->and(hrLabels(shopHeaderActions('/blog/authors')))->toBe(['Export authors', 'New author'])
        ->and(shopProps('/blog/authors')['orielBreadcrumbs'])->toBe([]);
});

it('opens each handle on its site in a new tab and hides the action for a blank handle', function () {
    $ada = Author::factory()->create(['name' => 'Ada', 'github_handle' => 'ada', 'twitter_handle' => 'ada_writes']);
    Author::factory()->create(['name' => 'Bob', 'github_handle' => null, 'twitter_handle' => '']);

    $table = blogAuthorsTable();
    $menu = $table['recordActions'][0]['children'];

    expect(array_column($menu, 'key'))->toBe(['view_github', 'view_twitter', 'edit', 'delete'])
        ->and(array_map(fn (array $item): ?string => $item['props']['icon'] ?? null, $menu))->toBe(['github', 'twitter', 'square-pen', 'trash-2'])
        ->and($menu[0]['props'])->toMatchArray(['label' => 'View GitHub', 'urlInNewTab' => true, 'color' => 'gray'])
        ->and($table['rows'][0]['_actionUrls'])->toBe(['view_github' => 'https://github.com/ada', 'view_twitter' => 'https://x.com/ada_writes'])
        ->and($table['rows'][0]['_hiddenActions'] ?? [])->toBe([])
        ->and($table['rows'][1]['_hiddenActions'])->toBe(['view_github', 'view_twitter'])
        ->and(array_map(fn (array $props): string => $props['modal']['heading'], $table['rows'][0]['_actionProps']))->toBe(['edit' => 'Edit Ada', 'delete' => 'Delete Ada'])
        ->and(hrLabels($table['toolbarActions']))->toBe(['Delete selected'])
        ->and($ada->exists)->toBeTrue();
});

it('creates and edits an author in the demo\'s modals, refusing a taken or invalid email, and deletes one and a selection', function () {
    Author::factory()->create(['email' => 'taken@example.com']);
    $create = shopHeaderActions('/blog/authors')[1];
    $valid = ['name' => 'Grace', 'email' => 'grace@example.com', 'bio' => '<p>Hi</p>', 'github_handle' => 'grace', 'twitter_handle' => null];

    expect(shopFieldNames($create))->toBe(['name', 'email', 'bio', 'github_handle', 'twitter_handle'])
        ->and($create['props']['modal'])->toMatchArray(['heading' => 'Create Author', 'width' => '4xl']);

    $this->post('/blog/authors/_oriel/call/create', [...$valid, 'email' => 'taken@example.com'])->assertSessionHasErrors('email');
    $this->post('/blog/authors/_oriel/call/create', [...$valid, 'email' => 'nope'])->assertSessionHasErrors('email');
    $this->post('/blog/authors/_oriel/call/create', [...$valid, 'name' => ''])->assertSessionHasErrors('name');
    $this->post('/blog/authors/_oriel/call/create', $valid)->assertSessionHasNoErrors()->assertRedirect();
    $grace = Author::query()->where('email', 'grace@example.com')->sole();

    expect(actionModalFill('/blog/authors', 'edit', $grace))->toMatchArray(['name' => 'Grace', 'github_handle' => 'grace']);
    $this->post("/blog/authors/_oriel/call/edit/{$grace->id}", [...$valid, 'name' => 'Grace Hopper'])->assertSessionHasNoErrors();
    expect($grace->fresh()->name)->toBe('Grace Hopper');

    $this->post("/blog/authors/_oriel/call/delete/{$grace->id}")->assertRedirect();
    $this->post('/blog/authors/_oriel/call/deleteBulk?bulk=1', ['mode' => 'all'])->assertRedirect();
    expect(Author::query()->count())->toBe(0);
});

it('exports the demo\'s columns under their labels and tells the reader when the file is ready', function () {
    Storage::fake('local');
    $ada = User::factory()->create(['email' => 'ada@example.com']);
    Author::factory()->create(['name' => 'Grace', 'email' => 'grace@example.com', 'github_handle' => 'grace', 'twitter_handle' => 'gh']);
    $export = shopHeaderActions('/blog/authors')[0];

    expect(collect($export['children'][0]['children'])->map(fn (array $flex): string => $flex['children'][1]['props']['default'])->all())
        ->toBe(['ID', 'Name', 'Email address', 'GitHub handle', 'Twitter handle', 'Created at', 'Last modified at']);

    $this->get('/blog/authors?as=ada@example.com')->assertOk();
    $this->post(route('blog-authors.export', ['action' => 'export']), ['columnMap' => [
        'id' => ['isEnabled' => false],
        'name' => ['isEnabled' => true, 'label' => 'Name'],
        'email' => ['isEnabled' => true, 'label' => 'Email address'],
        'github_handle' => ['isEnabled' => true, 'label' => 'GitHub handle'],
        'twitter_handle' => ['isEnabled' => false],
        'created_at' => ['isEnabled' => false],
        'updated_at' => ['isEnabled' => false],
    ]])->assertRedirect();

    $record = Export::query()->sole();
    $disk = $record->getFileDisk();
    $rows = collect($disk->files($record->getFileDirectory()))->filter(fn (string $file): bool => str_ends_with($file, '.csv'))->sort()->map(fn (string $file): string => (string) $disk->get($file))->implode('');

    expect($rows)->toContain('Name,"Email address","GitHub handle"')->toContain('Grace,grace@example.com,grace')
        ->and($record->getExporter([], [])::getCompletedNotificationBody($record->refresh()))->toBe('Your author export has completed and 1 row exported.');

    // The completion job, as ProjectExportTest runs it: the reader gets a database notification with the body and the download.
    (new ExportCompletion($record, ['name' => 'Name'], $record->getExporter([], [])->getFormats(), [], 'web'))->onConnection('database')->handle();

    expect($ada->notifications()->sole()->data)->toMatchArray(['body' => 'Your author export has completed and 1 row exported.'])
        ->and($ada->notifications()->sole()->data['downloads'][0]['label'])->toBe('Download .csv');
});

it('finds an author in global search, linking to the list addressing the view action, as the demo\'s does', function () {
    $author = Author::factory()->create(['name' => 'Grace Hopper']);

    expect(collect($this->getJson('/oriel/search?search=Hopper')->assertOk()->json('groups'))->firstWhere('label', 'Authors')['results'])
        ->toBe([['title' => 'Grace Hopper', 'url' => "/blog/authors?tableAction=view&tableActionRecord={$author->id}"]]);
});
