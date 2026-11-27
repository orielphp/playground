<?php

namespace App\Models\Blog;

use App\Models\Comment;
use Carbon\CarbonImmutable;
use Database\Factories\Blog\PostFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * `content` is HTML from a rich editor, `tags` a list of strings and `image` one path on the public
 * disk.
 *
 * @property CarbonImmutable|null $published_at
 */
class Post extends Model
{
    /** @use HasFactory<PostFactory> */
    use HasFactory;

    protected $table = 'blog_posts';

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['published_at' => 'date', 'tags' => 'array'];
    }

    /** The demo's test for Published: a publishing date today or earlier. */
    public function isPublished(): bool
    {
        return (bool) $this->published_at?->isPast();
    }

    /** @return BelongsTo<Author, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Author::class);
    }

    /** @return BelongsTo<PostCategory, $this> */
    public function postCategory(): BelongsTo
    {
        return $this->belongsTo(PostCategory::class);
    }

    /** @return MorphMany<Comment, $this> */
    public function comments(): MorphMany
    {
        return $this->morphMany(Comment::class, 'commentable');
    }
}
