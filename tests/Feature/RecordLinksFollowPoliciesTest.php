<?php

use App\Models\Blog\Post;
use App\Models\Project;
use App\Models\Shop\Brand;
use Illuminate\Support\Facades\Gate;

// A View or Edit link is the preset, so the ability it opens is asked: a policy that refuses the
// reader hides the link instead of drawing it for a 403 page.

class LinkPolicy
{
    /** @var list<string> */
    public static array $denied = [];

    public function viewAny(mixed $user = null): bool
    {
        return true;
    }

    public function view(mixed $user = null, mixed $record = null): bool
    {
        return ! in_array('view', self::$denied, true);
    }

    public function update(mixed $user = null, mixed $record = null): bool
    {
        return ! in_array('update', self::$denied, true);
    }

    public function delete(mixed $user = null, mixed $record = null): bool
    {
        return ! in_array('delete', self::$denied, true);
    }
}

beforeEach(function (): void {
    LinkPolicy::$denied = [];
    Gate::policy(Brand::class, LinkPolicy::class);
    Gate::policy(Post::class, LinkPolicy::class);
    Gate::policy(Project::class, LinkPolicy::class);
});

it('draws the brand row Edit link only for a reader who may update', function () {
    Brand::factory()->create();
    $hidden = fn (): array => findFirstNodeOfType(shopProps('/shop/brands')['envelope']['schema'], 'table')['props']['rows'][0]['_hiddenActions'] ?? [];

    expect($hidden())->not->toContain('edit');

    LinkPolicy::$denied = ['update'];

    expect($hidden())->toContain('edit');
});

it('draws the post edit page View link only for a reader who may view', function () {
    $post = Post::factory()->create();
    $labels = fn (): array => hrLabels(shopHeaderActions("/blog/posts/{$post->id}/edit"));

    expect($labels())->toBe(['View', 'Delete'])
        ->and(shopHeaderActions("/blog/posts/{$post->id}/edit")[0]['props']['url'])->toBe("/blog/posts/{$post->id}");

    LinkPolicy::$denied = ['view'];

    expect($labels())->toBe(['Delete']);
});

it('draws the project row Delete only for a reader who may delete', function () {
    Project::factory()->create();
    $hidden = fn (): array => findFirstNodeOfType(shopProps('/oriel-projects')['envelope']['schema'], 'table')['props']['rows'][0]['_hiddenActions'] ?? [];

    expect($hidden())->toContain('restore', 'forceDelete')->not->toContain('delete');

    LinkPolicy::$denied = ['delete'];

    expect($hidden())->toContain('delete');
});
