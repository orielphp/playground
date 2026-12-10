<?php

declare(strict_types=1);

use App\Models\Blog\Author;
use App\Models\Blog\Post;
use App\Models\Blog\PostCategory;
use App\Models\Comment;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Oriel\Oriel\Page;

// The Blog pages where only a browser proves them: the post form's slug from the title over the
// reactive round trip and its create landing on the view page, Quick publish from its key binding
// redrawing the publishing date in place, a category's View modal mounted from a row click with its
// labels beside the values, and the authors' split from md with the handle links that open a new tab.
// What each route accepts and refuses is tests/Feature/Blog, the cover upload included; the upload's
// browser round trip is ShopProductImagesTest.

/** Records every XHR's method and path from now on, in window.__blogRequests. */
const BLOG_RECORD_REQUESTS = <<<'JS'
(() => {
    window.__blogRequests = [];
    if (window.__blogRecorder) return;
    window.__blogRecorder = true;
    const open = XMLHttpRequest.prototype.open;
    XMLHttpRequest.prototype.open = function (method, url) {
        window.__blogRequests.push({ method: String(method).toUpperCase(), path: new URL(String(url), location.href).pathname });
        return open.apply(this, arguments);
    };
})()
JS;

it('fills the slug from the title, creates the post with its tags onto its view page, and publishes it from its key binding', function () {
    // Armed once the post is published: the page is drawn for a reader the policy then stops allowing.
    $refusing = false;
    Gate::before(function (?User $user, string $ability) use (&$refusing): ?bool {
        return $refusing && $ability === 'update' ? false : null;
    });
    Author::factory()->create(['name' => 'Ada Lovelace']);
    PostCategory::factory()->create(['name' => 'Frontend']);

    $page = withoutMotion(visit('/blog/posts/create'))->assertNoAccessibilityIssues();

    $page->fill(fieldControl('Title'), 'Writing CSS That Lasts')
        ->click('.oriel-rich-editor .ProseMirror')
        ->assertValue(fieldControl('Slug'), 'writing-css-that-lasts')
        ->type('.oriel-rich-editor .ProseMirror', 'Stylesheets age fast.')
        ->click('[data-oriel-select="author_id"] input')
        ->type('[data-oriel-select="author_id"] input', 'Ada')
        ->click('[role="option"] >> text="Ada Lovelace"')
        ->click('[data-oriel-select="post_category_id"] input')
        ->type('[data-oriel-select="post_category_id"] input', 'Front')
        ->click('[role="option"] >> text="Frontend"')
        ->type(fieldControl('Tags'), 'CSS')
        ->keys(fieldControl('Tags'), 'Enter')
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

    // D10 and D18: the drawn Unpublish is refused by the policy when pressed. Its call answers 403, the page says so in a
    // toast, and stays on the post with no error dialog framing the framework's Forbidden page (a refusal that is not
    // hidden() was a 404 here before).
    $refusing = true;
    $page->script(<<<'JS'
        (() => {
            window.__stayed = true;
            window.__blogStatuses = [];
            const open = XMLHttpRequest.prototype.open;
            const send = XMLHttpRequest.prototype.send;
            XMLHttpRequest.prototype.open = function (method, url) { this.__path = new URL(String(url), location.href).pathname; return open.apply(this, arguments); };
            XMLHttpRequest.prototype.send = function () {
                this.addEventListener('loadend', () => window.__blogStatuses.push({ path: this.__path, status: this.status }));
                return send.apply(this, arguments);
            };
        })()
        JS);
    $page->click('button >> text=Unpublish');

    eventually(fn () => expect($page->script('window.__blogStatuses'))->toBe([['path' => "/blog/posts/{$post->id}/_oriel/call/unpublish", 'status' => 403]]));
    eventually(fn () => expect($page->script('document.querySelector(\'[data-sonner-toast][data-type="error"]\')?.textContent'))->toBe('You are not allowed to make that change.'));
    // The press is answered: the button is usable again and the dialog, which Inertia draws for the response it is handed, is not there.
    eventually(fn () => expect($page->script('[...document.querySelectorAll("button")].find((button) => button.textContent.trim() === "Unpublish")?.disabled'))->toBeFalse());
    expect($page->script('document.getElementById("inertia-error-dialog")'))->toBeNull()
        ->and($page->script('window.__stayed === true && location.pathname'))->toBe("/blog/posts/{$post->id}")
        ->and($post->fresh()->published_at)->not->toBeNull();
    $page->assertNoJavaScriptErrors();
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

    // v5's TextColumn is text-sm: the medium name and the gray email read at one size, and the checkbox sits on the name's line.
    $type = $page->script(<<<'JS'
        (() => {
            const row = document.querySelector('[data-slot="table-layout-row"]');
            const leaf = (text) => [...row.querySelectorAll('*')].find((element) => element.childElementCount === 0 && element.textContent.trim() === text);
            const middle = (element) => { const box = element.getBoundingClientRect(); return box.top + box.height / 2; };
            const name = leaf('Ada Lovelace');
            return {
                sizes: [getComputedStyle(name).fontSize, getComputedStyle(leaf('ada@example.com')).fontSize],
                offset: Math.abs(middle(row.querySelector('[data-slot="table-select-row"]')) - middle(name.closest('[data-slot="table-cell-text"]'))),
            };
        })()
    JS);
    expect($type['sizes'])->toBe(['14px', '14px'])
        ->and($type['offset'])->toBeLessThanOrEqual(1);

    // The host's GitHub mark draws, sized and filled, at the handle and in the menu; the blank Twitter handle draws none.
    $mark = 'svg:has(path[d^="M12 .297"])';
    expect($page->script("[...document.querySelectorAll('[data-slot=\"table-layout-row\"] {$mark}')].map((svg) => [svg.getBoundingClientRect().width > 0, getComputedStyle(svg).fill !== 'none'])"))->toBe([[true, true]])
        ->and($page->script('document.querySelector(\'[data-slot="table-layout-row"] svg:has(path[d^="M23.953"])\')'))->toBeNull();

    $page->click('[data-slot="table-layout-row"]:has-text("Ada Lovelace") [data-slot="dropdown-menu-trigger"]');
    $page->assertVisible("[role=\"menuitem\"]:has-text(\"View GitHub\") {$mark}");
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

    // Positive control: the chunk is held and the placeholder is what is drawn. Read once the web font has arrived: its swap
    // re-wraps the page title (one 36px line) and moves every box below it, a shift the chunk has no part in. The page draws
    // its title only when the form family lands, and the face is requested at the first frame after that draw, so the font
    // is waited on after the draw and after two frames, or `fonts.ready` resolves before the request exists.
    eventually(function () use ($page, $boxes): void {
        expect(chunkGate($page)['held'])->not->toBeEmpty()
            ->and($boxes($page)['lazy'])->toBeTrue();
    });
    expect(settledScript($page, '(async () => { await new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve))); await document.fonts.ready; return [...document.fonts].some((face) => face.status === "loaded"); })()'))->toBeTrue();
    $before = $boxes($page);

    expect($before['lazy'])->toBeTrue();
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

it('opens a category\'s View modal from v5\'s tableAction address, and closing it takes the address back without a request', function () {
    $category = PostCategory::factory()->create(['name' => 'Frontend', 'slug' => 'frontend']);
    PostCategory::factory()->create(['name' => 'Backend', 'slug' => 'backend']);

    $page = withoutMotion(visit("/blog/categories?tableAction=view&tableActionRecord={$category->id}"));

    awaitDialogOpen($page)->assertSeeIn('[role="dialog"] [data-slot="dialog-title"]', 'View Frontend')->assertNoAccessibilityIssues();
    $page->script(BLOG_RECORD_REQUESTS);

    $page->keys('[role="dialog"]', ['Escape']);
    awaitDialogClosed($page);

    $page->assertScript('location.pathname + location.search', '/blog/categories')
        ->assertSee('Backend');
    expect($page->script('window.__blogRequests'))->toBe([]);
});

// D35 (round 38, daabc9b): an entry's action in a row's View modal is posted with that row's key. The click sends the call route ending in the second row's id, not the unfilled {key}, not its percent encoded form and not the first row's.
it('runs the name entry\'s action in the View modal of a row that is not the first, posting the call route with that row\'s key', function (string $mode) {
    $first = PostCategory::factory()->create(['name' => 'Backend', 'slug' => 'backend']);
    $second = PostCategory::factory()->create(['name' => 'Frontend', 'slug' => 'frontend']);

    $page = withoutMotion(visit('/blog/categories')->{$mode}())->assertSee('Frontend')
        ->click('[data-slot="table-body"] tr:has-text("Frontend") td >> nth=1');

    awaitDialogOpen($page)->assertSeeIn('[role="dialog"] [data-slot="dialog-title"]', 'View Frontend')->assertPresent('[role="dialog"] [data-slot="entry-action"]');
    $page->assertNoAccessibilityIssues();
    $page->script(BLOG_RECORD_REQUESTS);

    $page->click('[role="dialog"] [data-slot="entry-action"] button')
        ->assertSeeIn('[data-sonner-toast]', 'Reviewed the category Frontend');

    $posts = array_values(array_filter((array) $page->script('window.__blogRequests'), fn (mixed $request): bool => ((array) $request)['method'] === 'POST'));

    expect(array_map(fn (mixed $request): string => ((array) $request)['path'], $posts))->toBe(["/blog/categories/_oriel/call/review-category/{$second->id}"])
        ->and($second->id)->not->toBe($first->id);

    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
})->with(['light' => 'inLightMode', 'dark' => 'inDarkMode']);

it('lists only the post\'s comments on its Comments page, editing and deleting on the page\'s call route', function () {
    $post = Post::factory()->create(['title' => 'Writing CSS That Lasts']);
    $comment = Comment::factory()->create(['commentable_type' => Post::class, 'commentable_id' => $post->id, 'title' => 'Nice read']);
    Comment::factory()->create(['commentable_type' => Post::class, 'commentable_id' => Post::factory()->create()->id, 'title' => 'On another post']);

    $page = withoutMotion(visit("/blog/posts/{$post->id}/comments"))
        ->assertSee('Manage Writing CSS That Lasts Comments')
        ->assertSee('Nice read')
        ->assertDontSee('On another post')
        ->assertNoAccessibilityIssues();
    $page->script(BLOG_RECORD_REQUESTS);

    $page->click('[data-slot="table-body"] tr:has-text("Nice read") button:has-text("Edit")');
    awaitDialogOpen($page);
    // The bare EditAction, headed by the table's record title as v5's is.
    $page->assertSeeIn('[data-slot="dialog-title"]', 'Edit Nice read')
        ->assertNoAccessibilityIssues()
        ->assertValue(fieldControl('Title'), 'Nice read')
        ->fill(fieldControl('Title'), 'Nicer read')
        ->click('[role="dialog"] >> text="Save changes"');
    awaitDialogClosed($page)->assertSee('Nicer read');

    $page->click('[data-slot="table-body"] tr:has-text("Nicer read") button:has-text("Delete")')
        ->click('[role="alertdialog"] button:has-text("Delete")');
    awaitDialogClosed($page)->assertDontSee('Nicer read');

    // The edit modal's mount pass reads the comment on the page's own reactive endpoint; the writes are the rest.
    $writes = array_values(array_filter($page->script('window.__blogRequests'), fn (array $request): bool => $request['method'] !== 'GET' && ! str_ends_with($request['path'], '/'.Page::REACTIVE_SEGMENT)));

    expect($writes)->toBe([
        ['method' => 'POST', 'path' => "/blog/posts/{$post->id}/comments/_oriel/call/edit/{$comment->id}"],
        ['method' => 'POST', 'path' => "/blog/posts/{$post->id}/comments/_oriel/call/delete/{$comment->id}"],
    ])->and(Comment::query()->pluck('title')->all())->toBe(['On another post']);
});

it('opens a post\'s view and edit pages from the bare ViewAction and EditAction in its row menu, as the demo\'s presets do', function () {
    $post = Post::factory()->create(['title' => 'Writing CSS That Lasts']);
    $page = withoutMotion(visit('/blog/posts'))->assertSee('Writing CSS That Lasts');

    $page->click('[data-slot="table-body"] tr:has-text("Writing CSS That Lasts") [data-slot="dropdown-menu-trigger"]')
        ->click('[role="menuitem"] >> text=View');
    eventually(fn () => expect($page->script('location.pathname'))->toBe("/blog/posts/{$post->id}"));

    $page = withoutMotion(visit('/blog/posts'))->assertSee('Writing CSS That Lasts');
    $page->click('[data-slot="table-body"] tr:has-text("Writing CSS That Lasts") [data-slot="dropdown-menu-trigger"]')
        ->click('[role="menuitem"] >> text=Edit');
    eventually(fn () => expect($page->script('location.pathname'))->toBe("/blog/posts/{$post->id}/edit"));
    $page->assertNoJavaScriptErrors();
});

it('draws a long post\'s content whole on its view page, past the 20,000 bytes display once cut', function () {
    $paragraph = '<p>'.str_repeat('Every chapter of this long post is kept on its view page. ', 10).'</p>';
    $post = Post::factory()->create(['content' => str_repeat($paragraph, 60).'<p>The closing marker of this post.</p>']);

    expect(strlen($post->content))->toBeGreaterThan(30_000);

    withoutMotion(visit("/blog/posts/{$post->id}"))
        ->assertSee($post->title)
        ->assertSee('The closing marker of this post.')
        ->assertNoAccessibilityIssues();
});

it('answers a page form save the policy refuses with the forbidden toast and no error dialog (D21)', function () {
    $post = Post::factory()->create(['title' => 'Writing CSS That Lasts']);
    // Armed once the page is drawn: the page asked the same policy while it rendered.
    $answer = null;
    Gate::before(function (?User $user, string $ability) use (&$answer): ?Response {
        return $answer !== null && $ability === 'update' ? $answer : null;
    });

    $statuses = <<<'JS'
        (() => {
            window.__blogStatuses = [];
            if (window.__blogStatusProbe) return;
            window.__blogStatusProbe = true;
            const open = XMLHttpRequest.prototype.open;
            const send = XMLHttpRequest.prototype.send;
            XMLHttpRequest.prototype.open = function (method, url) { this.__sent = { method: String(method).toUpperCase(), path: new URL(String(url), location.href).pathname }; return open.apply(this, arguments); };
            XMLHttpRequest.prototype.send = function () {
                const sent = this.__sent;
                this.addEventListener('loadend', () => window.__blogStatuses.push({ ...sent, status: this.status }));
                return send.apply(this, arguments);
            };
        })()
        JS;
    $toasts = fn ($page) => $page->script('[...document.querySelectorAll(\'[data-sonner-toast][data-type="error"]\')].map((toast) => toast.textContent.trim())');
    $noDialog = fn ($page) => expect($page->script('document.getElementById("inertia-error-dialog")'))->toBeNull();

    $page = withoutMotion(visit("/blog/posts/{$post->id}/edit"))->assertVisible(fieldControl('Tags'));
    $answer = Response::deny();
    $page->script($statuses);
    // A tag, not the title: the title's live round trip is a request of its own that the same policy refuses.
    $page->type(fieldControl('Tags'), 'CSS')->keys(fieldControl('Tags'), 'Enter')->click('button[type="submit"] >> text="Save changes"');

    eventually(fn () => expect($page->script('window.__blogStatuses'))->toBe([['method' => 'PUT', 'path' => "/blog/posts/{$post->id}", 'status' => 403]]));
    eventually(fn () => expect($toasts($page))->toBe(['You are not allowed to make that change.']));
    eventually(fn () => expect($page->script('document.querySelector(\'button[type="submit"]\').disabled'))->toBeFalse());
    $noDialog($page);
    expect($page->script('[...document.querySelectorAll(\'[data-slot="field"]\')].find((field) => field.querySelector("label")?.textContent.trim() === "Tags").textContent'))->toContain('CSS')
        ->and($post->fresh()->tags)->toBe(['Laravel']);

    // The positive control: the same form, the reader allowed again, saves what it holds.
    $answer = null;
    $page->click('button[type="submit"] >> text="Save changes"');
    eventually(fn () => expect($post->fresh()->tags)->toBe(['Laravel', 'CSS']));
    $page->assertNoJavaScriptErrors();
});
