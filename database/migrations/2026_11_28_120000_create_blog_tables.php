<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Blog domain of the Filament demo under a `blog_` prefix. Its two Spatie columns become plain
 * ones: `tags` a JSON list for TagsInput, `image` one path on the public disk for FileUpload. A
 * post's comments live in the shared `comments` table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blog_authors', function (Blueprint $table) {
            $table->id();
            // NOCASE on names and titles: the demo's MySQL sorts them ignoring case, SQLite compares bytes.
            $table->string('name')->collation('NOCASE');
            $table->string('email')->unique();
            $table->string('photo')->nullable();
            $table->longText('bio')->nullable();
            $table->string('github_handle')->nullable();
            $table->string('twitter_handle')->nullable();
            $table->timestamps();
        });

        Schema::create('blog_post_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->collation('NOCASE');
            $table->string('slug')->unique();
            $table->longText('description')->nullable();
            $table->boolean('is_visible')->default(false);
            $table->string('seo_title', 60)->nullable();
            $table->string('seo_description', 160)->nullable();
            $table->timestamps();
        });

        Schema::create('blog_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('author_id')->nullable()->constrained('blog_authors')->cascadeOnDelete();
            $table->foreignId('post_category_id')->nullable()->constrained('blog_post_categories')->nullOnDelete();
            $table->string('title')->collation('NOCASE');
            $table->string('slug')->unique();
            $table->longText('content');
            $table->date('published_at')->nullable();
            $table->json('tags')->nullable();
            $table->string('image')->nullable();
            $table->string('seo_title', 60)->nullable();
            $table->string('seo_description', 160)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['blog_posts', 'blog_post_categories', 'blog_authors'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
