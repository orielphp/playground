<?php

declare(strict_types=1);

use App\Models\Blog\Post;
use App\Models\Blog\PostCategory;
use App\Models\Comment;

/**
 * Where focus lands when a modal that a control opened closes: on that control, whichever way the
 * modal closes. A modal drawn by the host has no reka trigger, so reka's own return (its trigger's
 * `focus()`) has nothing to focus and the page body keeps focus.
 */
const ROW_VIEW = '[data-slot="table-body"] tr:has-text("Nice read") td:last-child button:has-text("View")';

const ROW_VIEW_JS = '[...document.querySelectorAll(\'[data-slot="table-body"] td:last-child button\')].find((button) => button.textContent.trim() === "View")';

function commentsPage(): mixed
{
    $post = Post::factory()->create(['title' => 'Writing CSS That Lasts']);
    Comment::factory()->create(['commentable_type' => Post::class, 'commentable_id' => $post->id, 'title' => 'Nice read']);

    return withoutMotion(visit("/blog/posts/{$post->id}/comments")->inLightMode())->assertSee('Nice read');
}

/** Waits for focus to settle on the element a JS expression names, which is not the page body. */
function assertFocusOn(mixed $page, string $element): void
{
    eventually(fn () => expect($page->script("document.activeElement === ({$element})"))->toBeTrue(
        'focus is on '.$page->script('(document.activeElement?.tagName ?? "none") + " " + (document.activeElement?.textContent ?? "").trim().slice(0, 30)'),
    ));
}

it('returns focus to a plain action button when its modal closes with Escape', function () {
    $page = commentsPage();

    $page->keys('button:has-text("New comment")', 'Enter');
    awaitDialogOpen($page)->keys('[role="dialog"]', 'Escape');
    awaitDialogClosed($page);

    assertFocusOn($page, '[...document.querySelectorAll("button")].find((button) => button.textContent.trim() === "New comment")');
});

it('returns focus to a row action button when its modal closes with Escape', function () {
    $page = commentsPage();

    $page->keys(ROW_VIEW, 'Enter');
    awaitDialogOpen($page)->keys('[role="dialog"]', 'Escape');
    awaitDialogClosed($page);

    assertFocusOn($page, ROW_VIEW_JS);
});

it('returns focus to a row\'s record action button when its modal opened from a click on the row closes', function () {
    PostCategory::factory()->create(['name' => 'Frontend', 'slug' => 'frontend']);
    $page = withoutMotion(visit('/blog/categories')->inLightMode())
        ->click('[data-slot="table-body"] tr:has-text("Frontend") td >> nth=1');

    awaitDialogOpen($page)->keys('[role="dialog"]', 'Escape');
    awaitDialogClosed($page);

    assertFocusOn($page, 'document.querySelector(\'[data-slot="table-body"] [data-slot="table-record-action"] button\')');
});

it('returns focus to a row action button when its modal closes from its Close button', function () {
    $page = commentsPage();

    $page->keys(ROW_VIEW, 'Enter');
    awaitDialogOpen($page)->click('[role="dialog"] button:has-text("Close")');
    awaitDialogClosed($page);

    assertFocusOn($page, ROW_VIEW_JS);
});

it('returns focus to a row action button after a submit that leaves the page in place', function () {
    $page = commentsPage();

    $page->keys('[data-slot="table-body"] tr:has-text("Nice read") td:last-child button:has-text("Edit")', 'Enter');
    awaitDialogOpen($page)->fill(fieldControl('Title'), 'Nicer read')
        ->click('[role="dialog"] >> text="Save changes"');
    awaitDialogClosed($page)->assertSee('Nicer read');

    assertFocusOn($page, '[...document.querySelectorAll(\'[data-slot="table-body"] td:last-child button\')].find((button) => button.textContent.trim() === "Edit")');
});
