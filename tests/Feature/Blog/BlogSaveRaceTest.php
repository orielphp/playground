<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Blog\Post;
use App\Models\Comment;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;

// A background read that reaches the server between a save and the visit its redirect makes (a lazy
// manager of the page, or one another tab of the session loads) neither takes the save's errors nor
// its flash: the redirect's visit draws them. Proven here on the playground's own middleware stack,
// in request order, for each session store the test environment runs.

/** @return array<string, string> */
function bsrInertia(array $headers = []): array
{
    return ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request()), 'X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'text/html, application/xhtml+xml', ...$headers];
}

function bsrSend(string $id, string $method, string $url, array $headers = [], array $data = []): TestResponse
{
    $client = test()->withCookie(config('session.cookie'), $id);

    return $method === 'GET' ? $client->get($url, bsrInertia($headers)) : $client->put($url, $data, bsrInertia($headers));
}

/**
 * Saves the post with `$title` and returns the url the save redirects to.
 */
function bsrSave(string $id, Post $post, string $title): string
{
    $data = ['title' => $title, ...$post->only(['slug', 'content', 'author_id', 'post_category_id', 'tags']), 'published_at' => $post->published_at?->toDateString(), 'image' => null];
    $save = bsrSend($id, 'PUT', "/blog/posts/{$post->id}", ['Referer' => url("/blog/posts/{$post->id}/edit")], $data)->assertRedirect();

    return (string) parse_url((string) $save->headers->get('Location'), PHP_URL_PATH);
}

/** @return array{errors: array<string, mixed>, notifications: list<mixed>} */
function bsrDrawn(TestResponse $visit): array
{
    return ['errors' => (array) $visit->json('props.errors'), 'notifications' => $visit->json('props.oriel.notifications') ?? []];
}

dataset('session stores', ['array', 'file', 'database']);

dataset('reads between the save and its redirect', [
    'the page\'s lazy manager, marked by the renderer' => ['own', ['X-Inertia-Partial-Data' => 'regions.comments', 'X-Oriel-Background' => '1'], true],
    'another tab\'s manager, marked by the renderer' => ['other', ['X-Inertia-Partial-Data' => 'regions.comments', 'X-Oriel-Background' => '1'], true],
    'another tab\'s lazy list stats, marked by the renderer' => ['stats', ['X-Inertia-Partial-Data' => 'regions.widgets-header-0', 'X-Oriel-Background' => '1'], true],
    'another tab\'s deferred region, from a client that marks nothing' => ['deferred', ['X-Inertia-Partial-Data' => 'regions.roster'], true],
    // The control: a visit the reader made takes the flash, as any Laravel visit does.
    'a reader visit in another tab' => ['other', ['X-Inertia-Partial-Data' => 'regions.comments', 'X-Oriel-Background' => '0'], false],
]);

beforeEach(function () {
    config()->set('session.files', temporarySessionDirectory());
    $this->post = Post::factory()->create(['title' => 'Writing CSS That Lasts']);
    $this->other = Post::factory()->create(['title' => 'Grid Without Tears']);
    Comment::factory()->create(['commentable_type' => Post::class, 'commentable_id' => $this->other->id, 'title' => 'Nice read']);
});

afterEach(function () {
    // The file store's sessions land in the test's own directory, never in storage's.
    if (config('session.driver') === 'file') {
        expect(File::files((string) config('session.files')))->not->toBeEmpty()
            ->and((string) config('session.files'))->not->toStartWith(storage_path());
    }
    deleteTemporarySessionDirectory();
});

function bsrUrl(string $page): string
{
    return match ($page) {
        'own' => '/blog/posts/'.test()->post->id.'/edit',
        'other' => '/blog/posts/'.test()->other->id.'/edit',
        'stats' => '/hr/expenses',
        'deferred' => '/oriel-deferred',
    };
}

/** Opens the edit page with a fresh session, as the reader's first visit does, and returns the session id. */
function bsrSession(Post $post): string
{
    $session = app('session')->driver();
    $session->start();
    $id = $session->getId();
    bsrSend($id, 'GET', "/blog/posts/{$post->id}/edit")->assertOk();

    return $id;
}

it('draws a failed save\'s errors on its redirect when a read lands between them', function (string $driver, string $page, array $headers, bool $kept) {
    config()->set('session.driver', $driver);
    $id = bsrSession($this->post);

    $redirect = bsrSave($id, $this->post, '');
    $between = bsrSend($id, 'GET', bsrUrl($page), [...$headers, 'X-Inertia-Partial-Component' => (string) config('oriel.inertia.page_component')])->assertOk();
    $visit = bsrSend($id, 'GET', $redirect)->assertOk();

    expect($redirect)->toBe("/blog/posts/{$this->post->id}/edit")
        ->and(array_keys(bsrDrawn($between)['errors']))->toBe($kept ? [] : ['title'])
        ->and(array_keys(bsrDrawn($visit)['errors']))->toBe($kept ? ['title'] : []);
})->with('session stores')->with('reads between the save and its redirect');

it('draws a save\'s notification on its redirect when a read lands between them', function (string $driver, string $page, array $headers, bool $kept) {
    config()->set('session.driver', $driver);
    $id = bsrSession($this->post);

    $redirect = bsrSave($id, $this->post, 'Writing CSS That Lasts Longer');
    $between = bsrSend($id, 'GET', bsrUrl($page), [...$headers, 'X-Inertia-Partial-Component' => (string) config('oriel.inertia.page_component')])->assertOk();
    $visit = bsrSend($id, 'GET', $redirect)->assertOk();

    expect($this->post->fresh()->title)->toBe('Writing CSS That Lasts Longer')
        ->and(bsrDrawn($between)['notifications'])->toHaveCount($kept ? 0 : 1)
        ->and(bsrDrawn($visit)['notifications'])->toHaveCount($kept ? 1 : 0);
})->with('session stores')->with('reads between the save and its redirect');
