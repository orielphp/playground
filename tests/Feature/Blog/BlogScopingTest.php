<?php

use App\Models\Blog\Author;
use App\Models\Blog\Post;
use App\Models\Comment;
use App\Models\Shop\Product;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Oriel\Oriel\Exports\Models\Export;

// The Blog's writes over a set of rows touch only the rows their scope names: the comments manager's
// bulk delete reaches the post in the url and no other post's or product's comments, and the authors
// export holds only the rows the reader's search leaves in the table.

/** @return array{post: Post, other: Post, mine: list<int>, foreign: list<int>} */
function blogCommentsOnTwoPostsAndAProduct(): array
{
    $post = Post::factory()->create();
    $other = Post::factory()->create();
    $mine = Comment::factory()->count(2)->create(['commentable_type' => Post::class, 'commentable_id' => $post->id])->modelKeys();
    $foreign = [
        Comment::factory()->create(['commentable_type' => Post::class, 'commentable_id' => $other->id])->id,
        // The product shares the post's key, so a filter on the key alone would reach it.
        Comment::factory()->create(['commentable_type' => Product::class, 'commentable_id' => Product::factory()->create(['id' => $post->id])->id])->id,
    ];

    return ['post' => $post, 'other' => $other, 'mine' => $mine, 'foreign' => $foreign];
}

it('deletes every comment of the post in the url on select all, and no other post\'s or product\'s', function () {
    ['post' => $post, 'foreign' => $foreign] = blogCommentsOnTwoPostsAndAProduct();

    $this->post("/blog/posts/{$post->id}/comments/_oriel/call/deleteBulk?bulk=1", ['mode' => 'all'])->assertRedirect();

    expect($post->comments()->count())->toBe(0)
        ->and(Comment::query()->pluck('id')->sort()->values()->all())->toBe($foreign);
});

it('deletes only the named comments that belong to the post in the url, ignoring another post\'s and a product\'s', function () {
    ['post' => $post, 'mine' => $mine, 'foreign' => $foreign] = blogCommentsOnTwoPostsAndAProduct();

    $this->post("/blog/posts/{$post->id}/comments/_oriel/call/deleteBulk?bulk=1", ['mode' => 'explicit', 'records' => array_map('strval', [$mine[0], ...$foreign])]);

    expect(Comment::query()->pluck('id')->sort()->values()->all())->toBe([$mine[1], ...$foreign]);
});

it('exports only the authors the reader\'s search leaves in the table', function (?string $search, array $expected) {
    Storage::fake('local');
    User::factory()->create(['email' => 'ada@example.com']);
    Author::factory()->create(['name' => 'Grace Hopper', 'email' => 'grace@example.com']);
    Author::factory()->create(['name' => 'Ada Lovelace', 'email' => 'ada.lovelace@example.com']);

    $this->get('/blog/authors?as=ada@example.com')->assertOk();
    $columns = ['name' => ['isEnabled' => true, 'label' => 'Name'], ...array_fill_keys(['id', 'email', 'github_handle', 'twitter_handle', 'created_at', 'updated_at'], ['isEnabled' => false])];
    $this->post(route('blog-authors.export', ['action' => 'export', ...($search === null ? [] : ['search' => $search])]), ['columnMap' => $columns])->assertRedirect();

    $record = Export::query()->sole();
    $disk = $record->getFileDisk();
    $names = collect($disk->files($record->getFileDirectory()))
        ->filter(fn (string $file): bool => str_ends_with($file, '.csv') && ! str_contains($file, 'headers'))
        ->flatMap(fn (string $file): array => array_filter(explode("\n", (string) $disk->get($file))))
        ->map(fn (string $line): string => trim($line, '"'))
        ->sort()->values()->all();

    expect($names)->toBe($expected);
})->with([
    'searched' => ['Hopper', ['Grace Hopper']],
    'unsearched, the positive control' => [null, ['Ada Lovelace', 'Grace Hopper']],
]);
