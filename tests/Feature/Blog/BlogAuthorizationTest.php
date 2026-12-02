<?php

use App\Models\Blog\Author;
use App\Models\Blog\Post;
use App\Models\Blog\PostCategory;
use App\Models\Comment;
use App\Models\Shop\Customer;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;

// The Blog routes answer the refusals ADR-0155 gives the routes `routes()` registers: `viewAny`
// first, then each write's own ability, and a manager's writes ask the owner post's `update`. Each
// case checks nothing was written.

/** @return array<string, array{0: string, 1: string, 2: Closure(): array<string, mixed>}> */
function blogTableRoutes(): array
{
    return [
        'post image upload' => ['post', '/blog/posts/image', fn (): array => ['file' => UploadedFile::fake()->image('cover.jpg')]],
        'post editor attachment' => ['post', '/blog/posts/attachments', fn (): array => ['file' => UploadedFile::fake()->image('inline.png')]],
        'post toggle publish' => ['post', '/blog/posts/_oriel/call/toggle_publish/{draft}', fn (): array => []],
        'post publish' => ['post', '/blog/posts/{draft}/_oriel/call/quick_publish', fn (): array => []],
        'post unpublish' => ['post', '/blog/posts/{post}/_oriel/call/unpublish', fn (): array => []],
        'post delete' => ['post', '/blog/posts/_oriel/call/delete/{post}', fn (): array => []],
        'post bulk delete' => ['post', '/blog/posts/_oriel/call/deleteBulk?bulk=1', fn (): array => ['mode' => 'all']],
        'category create' => ['post', '/blog/categories/_oriel/call/create', fn (): array => ['name' => 'Refused', 'slug' => 'refused', 'is_visible' => true]],
        'category update' => ['post', '/blog/categories/_oriel/call/edit/{category}', fn (): array => ['name' => 'Refused', 'slug' => 'refused', 'is_visible' => true]],
        'category visibility' => ['post', '/blog/categories/_oriel/call/toggle_visibility/{category}', fn (): array => []],
        'category delete' => ['post', '/blog/categories/_oriel/call/delete/{category}', fn (): array => []],
        'category bulk delete' => ['post', '/blog/categories/_oriel/call/deleteBulk?bulk=1', fn (): array => ['mode' => 'all']],
        'author create' => ['post', '/blog/authors/_oriel/call/create', fn (): array => ['name' => 'Refused', 'email' => 'refused@example.com']],
        'author update' => ['post', '/blog/authors/_oriel/call/edit/{author}', fn (): array => ['name' => 'Refused', 'email' => 'refused@example.com']],
        'author delete' => ['post', '/blog/authors/_oriel/call/delete/{author}', fn (): array => []],
        'author bulk delete' => ['post', '/blog/authors/_oriel/call/deleteBulk?bulk=1', fn (): array => ['mode' => 'all']],
    ];
}

/** @return array{post: Post, draft: Post, category: PostCategory, author: Author, comment: Comment, snapshot: Closure(): array<string, mixed>} */
function blogAuthorizationRecords(): array
{
    $post = Post::factory()->create(['published_at' => now()->subDay()]);

    return [
        'post' => $post,
        'draft' => Post::factory()->draft()->create(),
        'category' => PostCategory::factory()->create(['is_visible' => true]),
        'author' => Author::factory()->create(),
        'comment' => Comment::factory()->create(['commentable_type' => Post::class, 'commentable_id' => $post->id]),
        'snapshot' => fn (): array => [
            Post::query()->get(['id', 'title', 'published_at'])->toArray(),
            PostCategory::query()->get(['id', 'name', 'is_visible'])->toArray(),
            Author::query()->get(['id', 'name'])->toArray(),
            Comment::query()->get(['id', 'title', 'commentable_id'])->toArray(),
        ],
    ];
}

/** @param  array<string, mixed>  $records */
function blogRouteUrl(string $url, array $records): string
{
    return strtr($url, ['{post}' => $records['post']->id, '{draft}' => $records['draft']->id, '{category}' => $records['category']->id, '{author}' => $records['author']->id, '{comment}' => $records['comment']->id]);
}

it('answers 403 on every Blog route for a reader viewAny refuses, and writes nothing', function (string $method, string $url, Closure $body) {
    $records = blogAuthorizationRecords();
    $before = ($records['snapshot'])();
    $this->actingAs(User::factory()->create());
    Gate::before(fn (User $user, string $ability): ?bool => $ability === 'viewAny' ? false : null);

    $this->json($method, blogRouteUrl($url, $records), $body())->assertForbidden();

    expect(($records['snapshot'])())->toBe($before);
})->with(blogTableRoutes());

it('answers every Blog route for a reader the policies allow, the positive control beside each refusal', function (string $method, string $url, Closure $body) {
    $records = blogAuthorizationRecords();
    $this->actingAs(User::factory()->create());
    Gate::before(fn (): bool => true);

    expect($this->json($method, blogRouteUrl($url, $records), $body())->status())->toBeIn([200, 302]);
})->with(blogTableRoutes());

it('answers 403 on each row write for a reader update refuses, and writes nothing', function (string $method, string $url, Closure $body) {
    $records = blogAuthorizationRecords();
    $before = ($records['snapshot'])();
    $this->actingAs(User::factory()->create());
    Gate::before(fn (User $user, string $ability): ?bool => $ability === 'update' ? false : null);

    $this->json($method, blogRouteUrl($url, $records), $body())->assertForbidden();

    expect(($records['snapshot'])())->toBe($before);
})->with(array_intersect_key(blogTableRoutes(), array_flip(['post toggle publish', 'category prefill', 'category update', 'category visibility', 'author prefill', 'author update'])));

// Code review P1-06: authorize() hides a view page header write from a reader update refuses, so its call finds no drawn action and answers 404, writing nothing.
it('answers 404 on each view page header write update refuses, and writes nothing', function (string $method, string $url, Closure $body) {
    $records = blogAuthorizationRecords();
    $before = ($records['snapshot'])();
    $this->actingAs(User::factory()->create());
    Gate::before(fn (User $user, string $ability): ?bool => $ability === 'update' ? false : null);

    $this->json($method, blogRouteUrl($url, $records), $body())->assertNotFound();

    expect(($records['snapshot'])())->toBe($before);
})->with(array_intersect_key(blogTableRoutes(), array_flip(['post publish', 'post unpublish'])));

it('answers 403 on the write each other ability guards, and writes nothing', function (string $ability, string $route) {
    $records = blogAuthorizationRecords();
    $before = ($records['snapshot'])();
    $this->actingAs(User::factory()->create());
    Gate::before(fn (User $user, string $asked): ?bool => $asked === $ability ? false : null);
    [$method, $url, $body] = blogTableRoutes()[$route];

    $this->json($method, blogRouteUrl($url, $records), $body())->assertForbidden();

    expect(($records['snapshot'])())->toBe($before);
})->with([
    'category create' => ['create', 'category create'],
    'category delete' => ['delete', 'category delete'],
    'author create' => ['create', 'author create'],
    'author delete' => ['delete', 'author delete'],
    'post delete' => ['delete', 'post delete'],
    'post bulk delete' => ['deleteAny', 'post bulk delete'],
    'category bulk delete' => ['deleteAny', 'category bulk delete'],
    'author bulk delete' => ['deleteAny', 'author bulk delete'],
]);

it('answers 403 on the post resource and comments manager routes for the ability each asks, and writes nothing', function (string $ability, string $method, string $url) {
    $records = blogAuthorizationRecords();
    $before = ($records['snapshot'])();
    $this->actingAs(User::factory()->create());
    Gate::before(fn (User $user, string $asked): ?bool => $asked === $ability ? false : null);
    $comment = ['title' => 'Refused', 'customer_id' => Customer::factory()->create()->id, 'is_visible' => true, 'content' => '<p>No.</p>'];

    $this->json($method, blogRouteUrl($url, $records), $comment)->assertForbidden();

    expect(($records['snapshot'])())->toBe($before);
})->with([
    'list' => ['viewAny', 'get', '/blog/posts'],
    'categories list' => ['viewAny', 'get', '/blog/categories'],
    'authors list' => ['viewAny', 'get', '/blog/authors'],
    'authors export' => ['viewAny', 'post', '/blog/authors/export/export'],
    'categories import' => ['viewAny', 'post', '/blog/categories/import/import'],
    'categories import example' => ['viewAny', 'get', '/blog/categories/import/import/example'],
    'options' => ['viewAny', 'get', '/blog/posts/options/author_id'],
    'view' => ['view', 'get', '/blog/posts/{post}'],
    'create' => ['create', 'post', '/blog/posts'],
    'update' => ['update', 'put', '/blog/posts/{post}'],
    'edit page' => ['update', 'get', '/blog/posts/{post}/edit'],
    'delete' => ['delete', 'delete', '/blog/posts/{post}'],
    'comment create' => ['update', 'post', '/blog/posts/{post}/comments/_oriel/call/create'],
    'comment update' => ['update', 'post', '/blog/posts/{post}/comments/_oriel/call/edit/{comment}'],
    'comment delete' => ['update', 'post', '/blog/posts/{post}/comments/_oriel/call/delete/{comment}'],
    'comment bulk delete' => ['update', 'post', '/blog/posts/{post}/comments/_oriel/call/deleteBulk?bulk=1'],
]);

it('refuses the Comments page and leaves its tab out when the reader may not list comments, keeping View and Edit', function () {
    $post = Post::factory()->create();
    $this->actingAs(User::factory()->create());
    Gate::before(fn (User $user, string $asked, array $arguments): ?bool => $asked === 'viewAny' && ($arguments[0] ?? null) === Comment::class ? false : null);

    $this->get("/blog/posts/{$post->id}/comments")->assertForbidden();

    expect(array_column(findFirstNodeOfType(shopProps("/blog/posts/{$post->id}")['envelope']['schema'], 'sub-navigation')['props']['items'], 'label'))->toBe(['View', 'Edit']);
});
