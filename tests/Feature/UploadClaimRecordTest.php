<?php

declare(strict_types=1);

use App\Models\Blog\Author;
use App\Models\Blog\Post;
use App\Models\Blog\PostCategory;
use App\Models\Project;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Oriel\Oriel\Uploads\Upload;

// ADR-0042 amendment (D9): a retained token an edit form minted names its record, and the claim
// refuses it for another record and for none. The playground's saves claim for the record they
// write and answer the refusal as the field's validation error (UploadClaims), never a 500.

beforeEach(function (): void {
    Storage::fake('public');
});

/** @return array<string, mixed> */
function claimPost(Post $post, string $token): array
{
    return ['title' => $post->title, 'slug' => $post->slug, 'content' => '<p>Hi</p>', 'author_id' => $post->author_id, 'post_category_id' => $post->post_category_id, 'published_at' => null, 'tags' => [], 'image' => $token];
}

function claimPostWithCover(string $slug): Post
{
    Storage::disk('public')->put("blog/posts/{$slug}.jpg", 'bytes');

    return Post::factory()->create(['slug' => $slug, 'image' => "blog/posts/{$slug}.jpg", 'author_id' => Author::factory(), 'post_category_id' => PostCategory::factory()]);
}

function claimRetainedToken(string $url): string
{
    return findFirstNodeOfType(shopProps($url)['envelope']['schema'], 'file-upload')['props']['files'][0]['value'];
}

it('refuses a token minted on another post\'s edit form with the field error, writing nothing', function (): void {
    $mine = claimPostWithCover('mine');
    $theirs = claimPostWithCover('theirs');
    $token = claimRetainedToken("/blog/posts/{$theirs->id}/edit");

    $this->put("/blog/posts/{$mine->id}", [...claimPost($mine, $token), 'title' => 'Changed'])->assertSessionHasErrors('image');

    expect($mine->fresh()->only(['title', 'image']))->toBe(['title' => $mine->title, 'image' => 'blog/posts/mine.jpg']);

    $this->put("/blog/posts/{$mine->id}", [...claimPost($mine, claimRetainedToken("/blog/posts/{$mine->id}/edit")), 'title' => 'Changed'])->assertSessionHasNoErrors();

    expect($mine->fresh()->title)->toBe('Changed');
});

it('refuses a token that names a record on a create form with the field error', function (): void {
    $theirs = claimPostWithCover('theirs');
    $token = claimRetainedToken("/blog/posts/{$theirs->id}/edit");

    $this->post('/blog/posts', [...claimPost($theirs, $token), 'slug' => 'fresh'])->assertSessionHasErrors('image');

    expect(Post::query()->where('slug', 'fresh')->exists())->toBeFalse();
});

it('refuses a project token minted on another project and leaves an omitted upload field alone', function (): void {
    Storage::disk('public')->put('project-briefs/a.pdf', 'a');
    Storage::disk('public')->put('project-briefs/b.pdf', 'b');
    $mine = Project::factory()->create(['brief_path' => 'project-briefs/a.pdf']);
    $theirs = Project::factory()->create(['brief_path' => 'project-briefs/b.pdf']);
    $token = claimRetainedToken("/oriel-projects/{$theirs->id}/edit");

    $this->put(route('projects.update', $mine), ['name' => 'Changed', 'status' => $mine->status, 'brief_path' => $token])->assertSessionHasErrors('brief_path');

    expect($mine->fresh()->only(['name', 'brief_path']))->toBe(['name' => $mine->name, 'brief_path' => 'project-briefs/a.pdf']);

    $this->put(route('projects.update', $mine), ['name' => 'Renamed', 'status' => $mine->status])->assertSessionHasNoErrors();

    expect($mine->fresh()->only(['name', 'brief_path']))->toBe(['name' => 'Renamed', 'brief_path' => 'project-briefs/a.pdf']);
});

it('refuses a pending token whose temporary file is gone before the save, creating no record', function (): void {
    $author = Author::factory()->create();
    $category = PostCategory::factory()->create();
    $descriptor = Upload::receive(UploadedFile::fake()->image('cover.jpg'), 'image');
    $payload = Upload::verify($descriptor->value, 'image');
    Storage::disk($payload['d'])->delete($payload['p']);

    $this->post('/blog/posts', ['title' => 'Gone', 'slug' => 'gone', 'content' => '<p>Hi</p>', 'author_id' => $author->id, 'post_category_id' => $category->id, 'published_at' => null, 'tags' => [], 'image' => $descriptor->value])->assertSessionHasErrors('image');

    expect(Post::query()->where('slug', 'gone')->exists())->toBeFalse();
});
