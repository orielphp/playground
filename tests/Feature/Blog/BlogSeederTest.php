<?php

use App\Models\Blog\Author;
use App\Models\Blog\Post;
use App\Models\Blog\PostCategory;
use App\Models\Comment;
use Carbon\CarbonImmutable;
use Database\Seeders\BlogSeeder;
use Database\Seeders\ShopSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Every blog row, the post comments and the drawn covers, as one digest. */
function blogChecksum(): string
{
    $rows = array_map(fn (string $table): string => DB::table($table)->orderBy('id')->get()->toJson(), ['blog_post_categories', 'blog_authors', 'blog_posts']);
    $comments = Comment::query()->where('commentable_type', Post::class)->orderBy('id')->get()->toJson();
    $images = array_map(fn (string $path): string => $path.sha1((string) Storage::disk('public')->get($path)), Storage::disk('public')->allFiles(BlogSeeder::IMAGES_DIRECTORY));

    return sha1(implode("\n", [...$rows, $comments, ...$images]));
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-15 10:00:00'));
    Storage::fake('public');
    $this->seed([ShopSeeder::class, BlogSeeder::class]);
});

it('seeds the same blog again under a frozen clock', function () {
    $first = blogChecksum();

    Comment::query()->where('commentable_type', Post::class)->delete();
    foreach (['blog_posts', 'blog_authors', 'blog_post_categories'] as $table) {
        DB::table($table)->delete();
    }
    Storage::disk('public')->deleteDirectory(BlogSeeder::IMAGES_DIRECTORY);
    $this->seed(BlogSeeder::class);

    expect(blogChecksum())->toBe($first);
});

it('seeds the demo\'s volumes with the hand placed rows the screens point at', function () {
    $posts = Post::query()->get();
    $comments = Comment::query()->where('commentable_type', Post::class)->get();

    expect(PostCategory::query()->count())->toBe(20)
        ->and(PostCategory::query()->where('is_visible', false)->pluck('id')->all())->toBe(BlogSeeder::HIDDEN_CATEGORIES)
        ->and(Author::query()->count())->toBe(10)
        ->and($posts->count())->toBeGreaterThanOrEqual(50)->toBeLessThanOrEqual(120)
        ->and($posts->groupBy('author_id')->map->count()->every(fn (int $count): bool => $count >= 5 && $count <= 12))->toBeTrue()
        ->and(Post::query()->find(BlogSeeder::CSS_POST)->only(['title', 'tags']))->toBe(['title' => 'Writing CSS That Lasts', 'tags' => ['CSS', 'Design Patterns']])
        ->and(Post::query()->find(BlogSeeder::CSS_POST)->isPublished())->toBeTrue()
        ->and(Post::query()->find(BlogSeeder::DRAFT_POST)->published_at)->toBeNull()
        ->and(Post::query()->find(BlogSeeder::UNCATEGORISED_POST)->post_category_id)->toBeNull()
        ->and(Author::query()->find(BlogSeeder::AUTHOR_WITHOUT_HANDLES)->only(['github_handle', 'twitter_handle']))->toBe(['github_handle' => null, 'twitter_handle' => null])
        ->and($posts->whereNotNull('published_at')->count() / $posts->count())->toBeGreaterThan(0.6)
        ->and($posts->every(fn (Post $post): bool => $post->published_at === null || $post->published_at->lte(now())))->toBeTrue()
        ->and($posts->every(fn (Post $post): bool => count($post->tags) >= 2 && count($post->tags) <= 5))->toBeTrue()
        ->and($comments->groupBy('commentable_id')->map->count()->every(fn (int $count): bool => $count >= 5 && $count <= 10))->toBeTrue()
        ->and($comments->min('id'))->toBe(BlogSeeder::FIRST_COMMENT)
        ->and($comments->every(fn (Comment $comment): bool => $comment->customer !== null))->toBeTrue();

    foreach ($posts as $post) {
        Storage::disk('public')->assertExists($post->image);
    }
});
