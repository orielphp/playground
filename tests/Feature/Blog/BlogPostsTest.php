<?php

use App\Models\Blog\Author;
use App\Models\Blog\Post;
use App\Models\Blog\PostCategory;
use App\Models\Comment;
use App\Models\Shop\Customer;
use App\Resources\Blog\PostResource;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Oriel\Oriel\Page;

// The blog posts resource at the envelope layer: the list with its status badge, date range filter and
// publish toggle, the create and edit form, the view page with Quick publish and Unpublish, the
// View, Edit and Comments sub navigation, and the post's Comments page.

/** @return array<string, mixed> The posts table's props. */
function blogPostsTable(string $query = ''): array
{
    return findFirstNodeOfType(shopProps('/blog/posts'.$query)['envelope']['schema'], 'table')['props'];
}

/** @return array<string, mixed> The table of the post's Comments page. */
function blogPostComments(Post $post): array
{
    return findFirstNodeOfType(shopProps("/blog/posts/{$post->id}/comments")['envelope']['schema'], 'table')['props'];
}

/** @return list<array<string, mixed>> Every text entry of the page's infolist, by label. */
function blogPostEntries(string $url): array
{
    $entries = [];
    $walk = function (array $node) use (&$walk, &$entries): void {
        if (in_array($node['type'] ?? null, ['text-entry', 'image-entry'], true)) {
            $entries[$node['props']['label']] = $node['props'];
        }

        foreach ([...array_values($node['slots'] ?? []), $node['children'] ?? []] as $children) {
            array_map($walk, $children);
        }
    };
    $walk(findFirstNodeOfType(shopProps($url)['envelope']['schema'], 'infolist'));

    return $entries;
}

it('lists the demo\'s columns with drafts first, then the newest publishing date, and a computed status badge', function () {
    $old = Post::factory()->create(['title' => 'Old news', 'published_at' => now()->subMonths(3)]);
    $new = Post::factory()->create(['title' => 'Fresh news', 'published_at' => now()->subDay()]);
    $draft = Post::factory()->draft()->create(['title' => 'Work in progress']);

    $table = blogPostsTable();

    expect(array_column($table['columns'], 'key'))->toBe(['image', 'title', 'slug', 'author.name', 'status', 'postCategory.name', 'published_at'])
        ->and(array_column(array_filter($table['columns'], fn (array $column): bool => (bool) ($column['toggledHiddenByDefault'] ?? false)), 'key'))->toBe(['slug', 'postCategory.name'])
        ->and(array_column($table['rows'], 'title'))->toBe(['Work in progress', 'Fresh news', 'Old news'])
        ->and(array_column($table['rows'], 'status'))->toBe([['value' => 'Draft', 'color' => 'primary'], ['value' => 'Published', 'color' => 'success'], ['value' => 'Published', 'color' => 'success']])
        ->and($table['rows'][0]['published_at'])->toBeNull()
        ->and($table['rows'][0]['image']['alt'])->toBe('View Work in progress')
        ->and(array_column($table['rows'], '_url'))->toBe(["/blog/posts/{$draft->id}", "/blog/posts/{$new->id}", "/blog/posts/{$old->id}"])
        ->and(hrLabels(shopHeaderActions('/blog/posts')))->toBe(['New post']);
});

it('filters by a publishing date range with a chip for each end', function () {
    Post::factory()->create(['title' => 'Spring', 'published_at' => '2026-04-10']);
    Post::factory()->create(['title' => 'Summer', 'published_at' => '2026-07-10']);
    Post::factory()->draft()->create(['title' => 'Draft']);

    $table = blogPostsTable('?'.http_build_query(['filter' => ['published_at' => ['published_from' => '2026-04-01', 'published_until' => '2026-05-01']]]));
    $filter = $table['filters'][0];

    expect(array_column($table['rows'], 'title'))->toBe(['Spring'])
        ->and(array_map(fn (array $field): string => $field['props']['name'], $filter['schema']))->toBe(['published_from', 'published_until'])
        ->and($filter['schema'][0]['props']['placeholder'])->toBe('Dec 18, '.now()->subYear()->format('Y'))
        ->and(array_column($filter['indicators'], 'label'))->toBe(['Published from Apr 1, 2026', 'Published until May 1, 2026']);
});

it('draws the row menu with Publish or Unpublish following the record, then View, Edit and Delete', function () {
    Post::factory()->draft()->create();
    Post::factory()->create(['published_at' => now()->subDay()]);

    $table = blogPostsTable();

    // The publish item's label, icon and colour follow each row, so the node carries none of them.
    expect(array_column($table['recordActions'][0]['children'], 'key'))->toBe(['toggle_publish', 'view', 'edit', 'delete'])
        ->and(array_map(fn (array $row): array => $row['_actionProps']['toggle_publish'], $table['rows']))->toBe([
            ['label' => 'Publish', 'color' => 'success', 'icon' => 'rocket'],
            ['label' => 'Unpublish', 'color' => 'warning', 'icon' => 'circle-x'],
        ])
        ->and(array_map(fn (array $item): ?string => $item['props']['icon'] ?? null, array_slice($table['recordActions'][0]['children'], 1)))->toBe(['eye', 'square-pen', 'trash-2'])
        ->and(hrLabels($table['toolbarActions']))->toBe(['Delete selected']);
});

it('toggles a post between draft and published from its row with the demo\'s closure', function () {
    $post = Post::factory()->draft()->create();

    $toast = fn (string $title): Closure => fn (array $toasts): bool => [end($toasts)['title'], end($toasts)['status']] === [$title, 'success'];

    $this->post("/blog/posts/_oriel/call/toggle_publish/{$post->id}")->assertRedirect()->assertSessionHas('oriel::notifications', $toast('Post published'));
    expect($post->fresh()->published_at?->toDateString())->toBe(now()->toDateString());

    $this->post("/blog/posts/_oriel/call/toggle_publish/{$post->id}")->assertRedirect()->assertSessionHas('oriel::notifications', $toast('Post unpublished'));
    expect($post->fresh()->published_at)->toBeNull();
});

it('titles the view page by the post and heads it with Quick publish on a draft, Unpublish on a published post, then Edit', function () {
    $draft = Post::factory()->draft()->create(['title' => 'Draft post']);
    $published = Post::factory()->create(['title' => 'Live post', 'published_at' => now()->subDay()]);
    $quick = shopHeaderActions("/blog/posts/{$draft->id}")[0];

    expect(findFirstNodeOfType(shopProps("/blog/posts/{$draft->id}")['envelope']['schema'], 'heading')['props']['content'])->toBe('Draft post')
        ->and(array_column(shopProps("/blog/posts/{$draft->id}")['orielBreadcrumbs'], 'label'))->toBe(['Posts', 'Draft post', 'View'])
        ->and(hrLabels(shopHeaderActions("/blog/posts/{$draft->id}")))->toBe(['Quick publish', 'Edit'])
        ->and($quick['props'])->toMatchArray(['color' => 'success', 'icon' => 'rocket', 'keyBindings' => ['mod+shift+p'], 'action' => "/blog/posts/{$draft->id}/_oriel/call/quick_publish"])
        ->and(hrLabels(shopHeaderActions("/blog/posts/{$published->id}")))->toBe(['Unpublish', 'Edit'])
        ->and(shopHeaderActions("/blog/posts/{$published->id}")[0]['props'])->toMatchArray(['color' => 'warning', 'icon' => 'circle-x']);
});

it('publishes and unpublishes from the view page with the demo\'s closures, answering a post already in that state as a missing action', function () {
    $post = Post::factory()->draft()->create();

    $this->post("/blog/posts/{$post->id}/_oriel/call/unpublish")->assertNotFound();
    $toast = fn (string $title, string $status): Closure => fn (array $toasts): bool => [end($toasts)['title'], end($toasts)['status']] === [$title, $status];

    $this->post("/blog/posts/{$post->id}/_oriel/call/quick_publish")->assertRedirect()->assertSessionHas('oriel::notifications', $toast('Post published', 'success'));
    expect($post->fresh()->isPublished())->toBeTrue();

    $this->post("/blog/posts/{$post->id}/_oriel/call/quick_publish")->assertNotFound();
    $this->post("/blog/posts/{$post->id}/_oriel/call/unpublish")->assertRedirect()->assertSessionHas('oriel::notifications', $toast('Post unpublished', 'warning'));
    expect($post->fresh()->published_at)->toBeNull();
});

it('lays the view page out as the demo: the details beside the cover from lg, a copyable slug, the date as a badge with its placeholder, the tags as badges, and the content collapsible', function () {
    Storage::fake('public')->put('blog/posts/cover.jpg', 'jpeg');
    $post = Post::factory()->draft()->create(['title' => 'Draft post', 'tags' => ['CSS', 'Testing'], 'image' => 'blog/posts/cover.jpg', 'content' => '<h2>Why</h2><p>Because.</p>', 'post_category_id' => null]);
    $entries = blogPostEntries("/blog/posts/{$post->id}");
    $schema = shopProps("/blog/posts/{$post->id}")['envelope']['schema'];

    expect(array_keys($entries))->toBe(['Title', 'Slug', 'Publishing date', 'Author', 'Category', 'Tags', 'Image', 'Content'])
        ->and($entries['Slug']['copyable'])->toBeTrue()
        ->and($entries['Publishing date'])->toMatchArray(['badge' => true, 'color' => 'success', 'placeholder' => 'Not published', 'value' => null])
        ->and($entries['Category'])->toMatchArray(['placeholder' => 'Uncategorized', 'value' => null])
        ->and($entries['Tags'])->toMatchArray(['badge' => true, 'color' => 'primary', 'value' => ['CSS', 'Testing']])->not->toHaveKey('listWithLineBreaks')
        ->and($entries['Image']['value']['value'])->toEndWith('/storage/blog/posts/cover.jpg')
        // The view's largest paint: requested at high priority once drawn.
        ->and($entries['Image']['extraImgAttributes'])->toBe(['fetchpriority' => 'high'])
        ->and($entries['Content']['value']['html'])->toContain('<h2>Why</h2>');

    $infolist = findFirstNodeOfType($schema, 'infolist');
    $flex = findFirstNodeOfType($infolist, 'flex');
    $content = $infolist['children'][1];

    expect($flex['props']['from'])->toBe('lg')
        ->and($flex['children'][1]['props'])->toMatchArray(['grow' => false, 'imageHeight' => '8rem'])
        ->and($content['props'])->toMatchArray(['heading' => 'Content', 'collapsible' => true]);
});

it('draws the demo\'s form on create, filling the slug from the title as it blurs', function () {
    $schema = shopProps('/blog/posts/create')['envelope']['schema'];
    $answer = $this->postJson('/blog/posts/create/'.Page::REACTIVE_SEGMENT, [
        Page::REACTIVE_KEY => ['state' => ['title' => 'Hello World'], 'updated' => 'title', Page::REACTIVE_FORM_KEY => '/blog/posts'],
    ], ['X-Inertia' => 'true'])->assertOk()->json('props.envelope.schema');

    expect(shopFieldNames(findFirstNodeOfType($schema, 'form')))->toBe(['title', 'slug', 'content', 'author_id', 'post_category_id', 'published_at', 'tags', 'image'])
        ->and(findFirstNodeNamed($schema, 'tags-input', 'tags')['props'])->toMatchArray(['placeholder' => 'New tag', 'color' => 'primary'])
        ->and(findFirstNodeNamed($schema, 'file-upload', 'image')['props'])->toMatchArray(['acceptedFileTypes' => ['image/jpeg']])
        ->and(findFirstNodeNamed($answer, 'text-input', 'slug')['props']['default'])->toBe('hello-world');
});

it('creates a post with its tags and cover, refusing a taken slug, and edits it keeping the cover', function () {
    Storage::fake('public');
    $author = Author::factory()->create();
    $category = PostCategory::factory()->create();
    Post::factory()->create(['slug' => 'taken']);
    $token = $this->post('/blog/posts/image', ['file' => UploadedFile::fake()->image('cover.jpg')])->assertOk()->json('value');
    $post = ['title' => 'Hello', 'slug' => 'hello', 'content' => '<p>Hi</p>', 'author_id' => $author->id, 'post_category_id' => $category->id, 'published_at' => null, 'tags' => ['PHP', 'CSS'], 'image' => $token];

    $this->post('/blog/posts', [...$post, 'slug' => 'taken'])->assertSessionHasErrors('slug');
    $this->post('/blog/posts', [...$post, 'author_id' => null])->assertSessionHasErrors('author_id');
    $this->post('/blog/posts', $post)->assertSessionHasNoErrors()->assertRedirect();

    $created = Post::query()->where('slug', 'hello')->sole();
    expect($created->tags)->toBe(['PHP', 'CSS'])
        ->and($created->image)->toStartWith('blog/posts/');
    Storage::disk('public')->assertExists($created->image);

    $retained = findFirstNodeOfType(shopProps("/blog/posts/{$created->id}/edit")['envelope']['schema'], 'file-upload')['props']['files'][0];
    $this->put("/blog/posts/{$created->id}", [...$post, 'title' => 'Hello again', 'image' => $retained['value'] ?? null])->assertSessionHasNoErrors();
    expect($created->fresh()->only(['title', 'slug', 'image']))->toBe(['title' => 'Hello again', 'slug' => 'hello', 'image' => $created->image]);
});

it('refuses an upload that is not a jpeg', function () {
    Storage::fake('public');

    $this->postJson('/blog/posts/image', ['file' => UploadedFile::fake()->image('cover.png')])->assertUnprocessable();
});

it('gives every Blog rich editor v5\'s Attach files, storing an image on the public disk and refusing a file that is not one', function () {
    Storage::fake('public');
    $post = Post::factory()->create();

    foreach ([
        findFirstNodeNamed(shopProps('/blog/posts/create')['envelope']['schema'], 'rich-editor', 'content'),
        findFirstNodeNamed(shopHeaderActions('/blog/categories')[1], 'rich-editor', 'description'),
        findFirstNodeNamed(shopHeaderActions('/blog/authors')[1], 'rich-editor', 'bio'),
        findFirstNodeNamed(blogPostComments($post)['headerActions'][0], 'rich-editor', 'content'),
    ] as $editor) {
        // The default toolbar, Attach files in it, is implied by the url and does not travel.
        expect($editor['props'])->not->toHaveKey('toolbarButtons')
            ->and($editor['props']['fileAttachmentsUrl'])->toBe('/blog/posts/attachments');
    }

    $answer = $this->post('/blog/posts/attachments', ['file' => UploadedFile::fake()->image('diagram.png')])->assertOk()->json();

    expect($answer['url'])->toContain('/storage/blog/attachments/');
    Storage::disk('public')->assertExists('blog/attachments/'.basename((string) parse_url($answer['url'], PHP_URL_PATH)));

    $this->post('/blog/posts/attachments', ['file' => UploadedFile::fake()->create('notes.txt', 1, 'text/plain')])->assertSessionHasErrors('file');
});

it('titles the edit page by the post with View and Delete, and deletes a post and a selection', function () {
    [$one, $two, $three] = Post::factory()->count(3)->create();

    expect(findFirstNodeOfType(shopProps("/blog/posts/{$one->id}/edit")['envelope']['schema'], 'heading')['props']['content'])->toBe($one->title)
        ->and(hrLabels(shopHeaderActions("/blog/posts/{$one->id}/edit")))->toBe(['View', 'Delete'])
        ->and(array_column(shopProps("/blog/posts/{$one->id}/edit")['orielBreadcrumbs'], 'label'))->toBe(['Posts', $one->title, 'Edit']);

    $this->delete("/blog/posts/{$one->id}")->assertRedirect('/blog/posts');
    $this->post('/blog/posts/_oriel/call/deleteBulk?bulk=1', ['mode' => 'explicit', 'records' => [(string) $two->id]])->assertRedirect();

    expect(Post::query()->pluck('id')->all())->toBe([$three->id]);
});

it('lists only the post\'s comments on its Comments page, titled as the demo\'s, a row opening View, with New comment and Delete selected', function () {
    $post = Post::factory()->create();
    Comment::factory()->create(['commentable_type' => Post::class, 'commentable_id' => $post->id, 'title' => 'Nice read', 'customer_id' => Customer::factory()->create(['name' => 'Grace Hopper'])->id]);
    Comment::factory()->create(['title' => 'On a product']);

    $props = shopProps("/blog/posts/{$post->id}/comments");
    $table = blogPostComments($post);

    expect(findFirstNodeOfType($props['envelope']['schema'], 'heading')['props']['content'])->toBe("Manage {$post->title} Comments")
        ->and(array_column($props['orielBreadcrumbs'], 'label'))->toBe(['Posts', $post->title, 'Comments'])
        ->and($table['regionUrl'] ?? null)->toBeNull();

    expect(array_column($table['columns'], 'key'))->toBe(['title', 'customer.name', 'is_visible'])
        ->and(array_column($table['rows'], 'title'))->toBe(['Nice read'])
        ->and(hrLabels($table['recordActions']))->toBe(['View', 'Edit', 'Delete'])
        ->and(array_map(fn (array $action): ?string => $action['props']['icon'] ?? null, $table['recordActions']))->toBe(['eye', 'square-pen', 'trash-2'])
        ->and($table['recordActions'][0]['props']['modal'])->toMatchArray(['width' => '4xl'])
        ->and($table['rows'][0]['_actionProps']['view']['modal']['heading'])->toBe('View Nice read')
        ->and($table['rows'][0]['_recordAction'])->toBe('view')
        ->and(hrLabels($table['headerActions']))->toBe(['New comment'])
        ->and(hrLabels($table['toolbarActions']))->toBe(['Delete selected'])
        ->and(findFirstNodeNamed($table['headerActions'][0], 'toggle', 'is_visible')['props']['default'])->toBeTrue();
});

it('links View, Edit and Comments as the demo\'s tabs above each of the three pages, marking the open one, with the comments on their own page only', function (string $page, string $active) {
    $post = Post::factory()->create();
    $schema = shopProps("/blog/posts/{$post->id}{$page}")['envelope']['schema'];
    $nav = findFirstNodeOfType($schema, 'sub-navigation')['props'];

    expect($nav['position'])->toBe('top')
        ->and(array_map(fn (array $item): array => [$item['label'], $item['url'], $item['icon'], $item['active'] ?? false], $nav['items']))->toBe([
            ['View', "/blog/posts/{$post->id}", 'eye', $active === 'View'],
            ['Edit', "/blog/posts/{$post->id}/edit", 'square-pen', $active === 'Edit'],
            ['Comments', "/blog/posts/{$post->id}/comments", 'message-square-text', $active === 'Comments'],
        ])
        ->and(shopProps("/blog/posts/{$post->id}{$page}")['regions'] ?? [])->not->toHaveKey('comments');
})->with(['view page' => ['', 'View'], 'edit page' => ['/edit', 'Edit'], 'comments page' => ['/comments', 'Comments']]);

it('writes a comment on the post the url names whatever the body names, and refuses one on another post\'s comment or a missing post', function () {
    $post = Post::factory()->create();
    $other = Post::factory()->create();
    $foreign = Comment::factory()->create(['commentable_type' => Post::class, 'commentable_id' => $other->id]);
    $customer = Customer::factory()->create();
    $comment = ['title' => 'Great', 'customer_id' => $customer->id, 'is_visible' => true, 'content' => '<p>Yes.</p>', 'commentable_type' => Post::class, 'commentable_id' => $other->id];

    $this->post("/blog/posts/{$post->id}/comments/_oriel/call/create", $comment)->assertSessionHasNoErrors()->assertRedirect();
    $this->post('/blog/posts/999999/comments/_oriel/call/create', $comment)->assertNotFound();
    $this->post("/blog/posts/{$post->id}/comments/_oriel/call/edit/{$foreign->id}", $comment)->assertNotFound();
    $this->post("/blog/posts/{$post->id}/comments/_oriel/call/delete/{$foreign->id}")->assertNotFound();
    $this->post("/blog/posts/{$post->id}/comments/_oriel/call/create", [...$comment, 'customer_id' => 999999])->assertSessionHasErrors('customer_id');

    expect($post->comments()->pluck('title')->all())->toBe(['Great'])
        ->and($other->comments()->pluck('id')->all())->toBe([$foreign->id]);
});

it('finds a post by title, author or category in global search with its detail lines, linking to its view page', function () {
    $post = Post::factory()->create(['title' => 'Writing CSS That Lasts', 'author_id' => Author::factory()->create(['name' => 'Ada Lovelace'])->id, 'post_category_id' => PostCategory::factory()->create(['name' => 'Frontend'])->id]);

    $results = collect($this->getJson('/oriel/search?search=CSS')->assertOk()->json('groups'))->firstWhere('label', 'Posts')['results'];

    expect($results)->toHaveCount(1)
        ->and($results[0])->toMatchArray(['title' => 'Writing CSS That Lasts', 'url' => "/blog/posts/{$post->id}", 'details' => ['Author' => 'Ada Lovelace', 'Category' => 'Frontend']])
        ->and(collect($this->getJson('/oriel/search?search=Lovelace')->json('groups'))->firstWhere('label', 'Posts')['results'][0]['title'])->toBe('Writing CSS That Lasts')
        ->and(PostResource::getGloballySearchableAttributes())->toBe(['title', 'slug', 'author.name', 'postCategory.name']);
});
