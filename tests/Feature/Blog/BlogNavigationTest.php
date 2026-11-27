<?php

use App\Models\Blog\Post;

// The Blog group in the sidebar, after Projects as the demo places it: Posts, Post Categories and
// Authors with their icons and no badges.

it('places the Blog group after Projects in the demo\'s order, with no badges', function () {
    Post::factory()->draft()->create();

    $groups = collect(shopProps('/blog/posts')['orielNavigation']['groups'])->keyBy(fn (array $group): string => $group['label'] ?? '');

    expect($groups->keys()->search('Blog'))->toBe($groups->keys()->search('Projects') + 1)
        ->and($groups['Blog']['items'])->toBe([
            ['label' => 'Posts', 'url' => '/blog/posts', 'icon' => 'file-text'],
            ['label' => 'Post Categories', 'url' => '/blog/categories', 'icon' => 'layers'],
            ['label' => 'Authors', 'url' => '/blog/authors', 'icon' => 'users'],
        ]);
});
