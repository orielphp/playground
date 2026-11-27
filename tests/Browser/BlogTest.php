<?php

declare(strict_types=1);

use App\Models\Blog\Author;
use App\Models\Blog\Post;
use App\Models\Blog\PostCategory;
use App\Models\Comment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

// The Blog pages where only a browser proves them: the post form's slug from the title over the
// reactive round trip and its create landing on the view page, Quick publish from its key binding
// redrawing the publishing date in place, a category's View modal mounted from a row click with its
// labels beside the values, and the authors' split from md with the handle links that open a new tab.
// What each route accepts and refuses is tests/Feature/Blog, the cover upload included; the upload's
// browser round trip is ShopProductImagesTest.

function blogField(string $label, string $control = 'input'): string
{
    return '[data-slot="field"]:has(label:text-is("'.$label.'")) '.$control;
}

it('fills the slug from the title, creates the post with its tags onto its view page, and publishes it from its key binding', function () {
    Author::factory()->create(['name' => 'Ada Lovelace']);
    PostCategory::factory()->create(['name' => 'Frontend']);

    $page = withoutMotion(visit('/blog/posts/create'))->assertNoAccessibilityIssues();

    $page->fill(blogField('Title'), 'Writing CSS That Lasts')
        ->click('.oriel-rich-editor .ProseMirror')
        ->assertValue(blogField('Slug'), 'writing-css-that-lasts')
        ->type('.oriel-rich-editor .ProseMirror', 'Stylesheets age fast.')
        ->click('[data-oriel-select="author_id"] input')
        ->type('[data-oriel-select="author_id"] input', 'Ada')
        ->click('[role="option"] >> text="Ada Lovelace"')
        ->click('[data-oriel-select="post_category_id"] input')
        ->type('[data-oriel-select="post_category_id"] input', 'Front')
        ->click('[role="option"] >> text="Frontend"')
        ->type(blogField('Tags'), 'CSS')
        ->keys(blogField('Tags'), 'Enter')
        ->click('button[type="submit"] >> text="Create"')
        ->assertSee('Not published');

    $post = Post::query()->sole();

    expect($post->only(['title', 'slug', 'tags', 'published_at']))->toBe(['title' => 'Writing CSS That Lasts', 'slug' => 'writing-css-that-lasts', 'tags' => ['CSS'], 'published_at' => null]);
    $page->assertPathIs("/blog/posts/{$post->id}")->assertNoAccessibilityIssues();

    // Pressed on another action's button, not Quick publish's: the binding fires wherever focus is.
    $page->keys('Edit', 'ControlOrMeta+Shift+p')
        ->assertSee('Post published')
        ->assertDontSee('Not published')
        ->assertSee(now()->format('M j, Y'))
        ->assertVisible('button >> text=Unpublish')
        ->assertNoJavaScriptErrors();

    expect($post->fresh()->published_at?->toDateString())->toBe(now()->toDateString());
});

it('opens a category\'s View modal from a click on its row, its labels beside the values, and scans it open', function () {
    PostCategory::factory()->create(['name' => 'Frontend', 'slug' => 'frontend', 'description' => null]);

    $page = withoutMotion(visit('/blog/categories'))->assertNoAccessibilityIssues()
        ->click('[data-slot="table-body"] tr:has-text("Frontend") td >> nth=1');

    awaitDialogOpen($page)->assertSee('No description');

    $layout = $page->script(<<<'JS'
        (() => {
            const dialog = document.querySelector('[role="dialog"]');
            const label = [...dialog.querySelectorAll('label, dt, [data-slot="field-label"], [data-slot="entry-label"]')].find((element) => element.textContent.trim() === 'Slug');
            const value = [...dialog.querySelectorAll('*')].find((element) => element.childElementCount === 0 && element.textContent.trim() === 'frontend');
            const a = label.getBoundingClientRect();
            const b = value.getBoundingClientRect();
            return { beside: b.left > a.right, sameRow: Math.abs(a.top - b.top) < a.height };
        })()
    JS);

    expect($layout)->toBe(['beside' => true, 'sameRow' => true]);
    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('draws each author as two stacks side by side from md and stacked below it, the handle links opening a new tab and missing for a blank handle', function () {
    Author::factory()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'github_handle' => 'ada', 'twitter_handle' => null]);

    $page = resizeAndSettle(withoutMotion(visit('/blog/authors')), 1280)->assertSee('Ada Lovelace');
    $stacks = <<<'JS'
        (() => {
            const row = document.querySelector('[data-slot="table-layout-row"]');
            const name = [...row.querySelectorAll('*')].find((element) => element.childElementCount === 0 && element.textContent.trim() === 'Ada Lovelace').getBoundingClientRect();
            const handle = [...row.querySelectorAll('*')].find((element) => element.childElementCount === 0 && element.textContent.trim() === 'ada').getBoundingClientRect();
            return { beside: handle.left > name.right, below: handle.top >= name.bottom };
        })()
    JS;

    expect($page->script($stacks))->toBe(['beside' => true, 'below' => false]);

    $page->click('[data-slot="table-layout-row"]:has-text("Ada Lovelace") [data-slot="dropdown-menu-trigger"]');
    $page->assertVisible('[role="menuitem"] >> text=View GitHub')
        ->assertMissing('[role="menuitem"] >> text=View Twitter');

    // The new tab itself is the browser's: record what the client asks of it.
    $page->script('(() => { window.__opened = []; window.open = (...args) => { window.__opened.push(args); return null; }; })()');
    $page->click('[role="menuitem"] >> text=View GitHub');
    eventually(fn () => expect($page->script('window.__opened'))->toBe([['https://github.com/ada', '_blank', 'noopener']]));

    resizeAndSettle($page, 390, 844);
    expect($page->script($stacks))->toBe(['beside' => false, 'below' => true]);

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('draws a failed save\'s errors on the edit page when the lazy comments manager\'s read lands between the save and its redirect', function () {
    $post = Post::factory()->create(['title' => 'Writing CSS That Lasts', 'content' => str_repeat('<p>A paragraph long enough to push the comments below the fold.</p>', 30)]);
    Comment::factory()->create(['commentable_type' => Post::class, 'commentable_id' => $post->id, 'title' => 'Nice read']);

    // Opened from the view page, so the probe is in place before the edit page's first request.
    $page = resizeAndSettle(withoutMotion(visit("/blog/posts/{$post->id}")), 1280, 720)->assertSee('Writing CSS That Lasts');
    $page->script(holdBackgroundReads('/blog/posts/'.$post->id.'$'));
    $page->click(':is(a, button):text-is("Edit")')->assertValue(blogField('Title'), 'Writing CSS That Lasts');

    // The manager asks for its rows once on screen; the probe holds that read in the browser.
    $page->script('document.querySelector(\'[data-slot="table-loading-live"]\').scrollIntoView({ block: "center" })');
    eventually(fn () => expect(array_column(array_filter(backgroundReadRequests($page), fn (array $request): bool => $request['held'] && ! $request['aborted']), 'background'))->toBe([true]));
    $page->assertDontSee('Nice read');

    $page->fill(blogField('Title'), '')->click('button >> text=Save changes');

    // Every request has ended, the held ones included, which the save's visit cancelled in the
    // page and which still reached the server behind the save, as a read the network delayed does.
    eventually(fn () => expect(collect(backgroundReadRequests($page))->every(fn (array $request): bool => $request['done'] && (! $request['held'] || $request['status'] !== null)))->toBeTrue());
    $requests = collect(backgroundReadRequests($page));
    $save = $requests->sole(fn (array $request): bool => $request['method'] === 'PUT');
    $late = $requests->filter(fn (array $request): bool => $request['held']);

    expect($save['status'])->toBe(200)
        ->and($late)->not->toBeEmpty()
        ->and($late->every(fn (array $request): bool => $request['background'] && $request['status'] === 200 && $request['sentAt'] > $save['sentAt']))->toBeTrue();

    $page->assertSee('The title field is required.')->assertSee('Nice read')->assertNoJavaScriptErrors();
});

it('draws a failed save\'s errors when another tab of the session loads a manager between the save and its redirect', function (string $marker, bool $errorsDrawn) {
    $post = Post::factory()->create(['title' => 'Writing CSS That Lasts']);
    $other = Post::factory()->create(['title' => 'Grid Without Tears']);
    Comment::factory()->create(['commentable_type' => Post::class, 'commentable_id' => $other->id, 'title' => 'Nice read']);

    $page = resizeAndSettle(withoutMotion(visit("/blog/posts/{$post->id}/edit")), 1280, 720)->assertValue(blogField('Title'), 'Writing CSS That Lasts');

    // The second tab, in the same browser and so the same session, opens the other post's view page,
    // takes the probe, and goes on to its edit page, whose comments manager asks for its rows as it mounts.
    $page->script('window.__tab = window.open('.json_encode("/blog/posts/{$other->id}").')');
    eventually(fn () => expect($page->script('[...window.__tab.document.querySelectorAll("a, button")].some((element) => element.textContent.trim() === "Edit")'))->toBeTrue());
    $page->script('window.__tab.eval('.json_encode(holdBackgroundReads('(?!)')).')');
    // The control row rewrites a background read's marker, so the read is one the reader made in that tab.
    $page->script('(() => { const proto = window.__tab.XMLHttpRequest.prototype; const set = proto.setRequestHeader; proto.setRequestHeader = function (name, value) { return set.call(this, name, String(name).toLowerCase() === "x-oriel-background" && String(value) === "1" ? '.json_encode($marker).' : value); }; })()');
    $page->script('[...window.__tab.document.querySelectorAll("a, button")].find((element) => element.textContent.trim() === "Edit").click()');
    $held = fn (): array => array_map(static fn (mixed $entry): array => (array) $entry, (array) $page->script('window.__tab.__bg.filter((request) => request.held && request.partial === "regions.comments")'));
    // A read the view page asked for may be held too, and aborted by the visit to the edit page.
    eventually(fn () => expect(collect($held())->where('aborted', false)->count())->toBe(1));

    // This tab's save sends the other tab's read right behind it, before the redirect it answers with.
    $page->script(holdBackgroundReads('/blog/posts/'.$post->id.'$'));
    $page->script('(() => { const own = window.__bgRelease; window.__bgRelease = () => { own(); window.__tab.__bgRelease(); }; })()');
    $page->fill(blogField('Title'), '')->click('button >> text=Save changes');

    eventually(fn () => expect(collect($held())->every(fn (array $request): bool => $request['done'] && $request['status'] === 200))->toBeTrue());
    eventually(fn () => expect(collect(backgroundReadRequests($page))->every(fn (array $request): bool => $request['done']))->toBeTrue());
    $save = collect(backgroundReadRequests($page))->sole(fn (array $request): bool => $request['method'] === 'PUT');

    expect($save['status'])->toBe(200)
        ->and(collect($held())->where('aborted', false)->sole()['headers'])->toContain(['X-Oriel-Background', $marker]);

    $errorsDrawn
        ? $page->assertSee('The title field is required.')
        : $page->assertDontSee('The title field is required.');
    $page->assertNoJavaScriptErrors();
})->with([
    'a background read' => ['1', true],
    // The control: a visit the reader made in the other tab takes the flash, as any Laravel visit does.
    'a reader visit' => ['0', false],
]);

it('holds the rich editor\'s toolbar and surface boxes while its chunk is held, so the form does not move when Tiptap mounts', function (int $width) {
    $post = Post::factory()->create(['content' => '<p>Short.</p>']);
    $boxes = fn ($page): array => $page->script(<<<'JS'
        (() => {
            const field = [...document.querySelectorAll('[data-slot="field"]')].find((frame) => frame.querySelector('.oriel-rich-field'));
            const rect = (element) => { const box = element.getBoundingClientRect(); return [box.left, box.top + window.scrollY, box.width, box.height]; };
            const surface = field.querySelector('.oriel-rich-editor');
            return { lazy: field.hasAttribute('data-oriel-lazy'), mounted: !!field.querySelector('.ProseMirror'), toolbar: rect(surface.previousElementSibling), surface: rect(surface), field: rect(field) };
        })()
        JS);
    $page = gateChunks(resizeAndSettle(visit('/'), $width), 'RichEditor2.vue');
    $page->navigate("/blog/posts/{$post->id}/edit", ['waitUntil' => 'domcontentloaded']);

    // Positive control: the chunk is held and the placeholder is what is drawn.
    $before = eventually(function () use ($page, $boxes): array {
        expect(chunkGate($page)['held'])->not->toBeEmpty();

        return tap($boxes($page), fn (array $drawn) => expect($drawn['lazy'])->toBeTrue());
    });
    $page->script('window.__shifts = []; new PerformanceObserver((list) => window.__shifts.push(...list.getEntries().map((entry) => entry.value))).observe({ type: "layout-shift" }); true');

    chunkGate($page, release: 'RichEditor2.vue');
    $after = eventually(fn (): array => tap($boxes($page), fn (array $drawn) => expect($drawn['mounted'])->toBeTrue()));

    expect($after['toolbar'])->toBe($before['toolbar'])
        ->and($after['surface'])->toBe($before['surface'])
        ->and($after['field'])->toBe($before['field'])
        ->and($page->script('window.__shifts'))->toBe([]);

    $page->assertNoAccessibilityIssues();
})->with([412, 1350]);

it('names the view page\'s copyable slug by the text it draws, and fetches its cover first', function () {
    Storage::fake('public')->put('blog/posts/cover.jpg', UploadedFile::fake()->image('cover.jpg')->getContent());
    $post = Post::factory()->create(['image' => 'blog/posts/cover.jpg']);
    $page = withoutMotion(visit("/blog/posts/{$post->id}"))->assertSee($post->title);
    $page->assertPresent('dd img[src$="/storage/blog/posts/cover.jpg"]');

    $axe = axeRule($page, 'label-content-name-mismatch');

    expect($axe['violations'])->toBe([])
        ->and($axe['passes'])->toBeGreaterThan(0)
        ->and($page->script('(() => { const image = document.querySelector(\'dd img[src$="/storage/blog/posts/cover.jpg"]\'); return [image.loading, image.getAttribute("fetchpriority")]; })()'))->toBe(['auto', 'high']);
});
