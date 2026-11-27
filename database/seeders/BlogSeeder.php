<?php

namespace Database\Seeders;

use App\Models\Blog\Post;
use Carbon\CarbonImmutable;
use Faker\Factory as FakerFactory;
use Faker\Generator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The Blog's demo data, as the Filament demo seeds it: 20 post categories, 10 authors with 5 to 12
 * posts each over the last 24 months (a weighted, growing cadence, 80% published, 85% categorised,
 * 2 to 5 tags), and 5 to 10 customer comments per post, with hand placed rows the screens and their
 * tests point at by id.
 *
 * Deterministic in the manner of ShopSeeder: one seeded faker, every id written, every date an
 * offset from now(), bulk inserts. Run after ShopSeeder, whose customers write the comments.
 */
class BlogSeeder extends Seeder
{
    public const string IMAGES_DIRECTORY = 'blog/posts';

    /** The search target: "CSS" finds it, with its author and category as detail lines. */
    public const int CSS_POST = 1;

    public const int DRAFT_POST = 2;

    public const int UNCATEGORISED_POST = 3;

    /** No GitHub or Twitter handle, so neither url action draws. */
    public const int AUTHOR_WITHOUT_HANDLES = 10;

    public const array HIDDEN_CATEGORIES = [17, 18, 19, 20];

    /** Comment ids start here, clear of the product comments ShopSeeder writes. */
    public const int FIRST_COMMENT = 100_001;

    private const array CATEGORIES = [
        'Backend', 'Frontend', 'DevOps', 'Testing', 'Databases', 'Security', 'Performance', 'Architecture', 'Accessibility', 'APIs',
        'Tooling', 'Career', 'Open Source', 'Design Systems', 'Mobile', 'Cloud', 'Archive', 'Drafts Lab', 'Internal', 'Retired',
    ];

    private const array TAGS = ['Laravel', 'PHP', 'JavaScript', 'CSS', 'DevOps', 'Testing', 'API', 'Security', 'Performance', 'Architecture', 'Git', 'Database', 'Accessibility', 'Deployment', 'Design Patterns'];

    /** [title, category, opening paragraph] */
    private const array TOPICS = [
        ['Writing CSS That Lasts', 'Frontend', 'Stylesheets age faster than any other part of a codebase. A few habits keep them readable years later.'],
        ['Shipping Small Pull Requests', 'Tooling', 'A change a reviewer can hold in their head gets a better review and lands sooner.'],
        ['Indexes Your Queries Are Missing', 'Databases', 'Most slow pages trace back to one query scanning a table it could have looked up.'],
        ['Queues Without Surprises', 'Backend', 'Moving work off the request makes pages fast, as long as the jobs can fail and run again safely.'],
        ['Forms Everyone Can Use', 'Accessibility', 'A form that works with a keyboard and a screen reader works better for everyone else too.'],
        ['Designing Error Responses', 'APIs', 'Clients read your errors more often than you think. Give them a shape they can rely on.'],
        ['Deploys Nobody Notices', 'DevOps', 'A release should be a non event: no downtime, a quick way back, and a health check that means something.'],
        ['Tests That Explain Themselves', 'Testing', 'A failing test is a message to the next reader. Name it for the behaviour it protects.'],
        ['Caching With a Clear Conscience', 'Performance', 'Every cache is a promise about when data may be stale. Write the promise down.'],
        ['Boundaries Between Modules', 'Architecture', 'A module earns its place when its interface is much smaller than what it hides.'],
        ['Secrets Out of the Repository', 'Security', 'Credentials in version control outlive every rotation. Keep them where only the runtime reads them.'],
        ['A Branching Model for Small Teams', 'Tooling', 'Short lived branches and a green main beat any diagram of long running ones.'],
    ];

    private Generator $faker;

    private CarbonImmutable $now;

    /** @var array<string, list<array<string, mixed>>> */
    private array $rows = [];

    public function run(): void
    {
        // As ShopSeeder: a stray Faker\Generator calls mt_srand() when freed, so free any now.
        gc_collect_cycles();
        $this->faker = FakerFactory::create('en_US');
        $this->faker->seed(2027);
        $this->now = CarbonImmutable::now()->startOfSecond();
        $this->rows = ['blog_post_categories' => [], 'blog_authors' => [], 'blog_posts' => [], 'comments' => []];
        Storage::disk('public')->deleteDirectory(self::IMAGES_DIRECTORY);

        $this->categories();
        $this->authorsAndPosts();

        DB::transaction(function (): void {
            foreach (['blog_post_categories', 'blog_authors', 'blog_posts', 'comments'] as $table) {
                foreach (array_chunk($this->rows[$table], 500) as $chunk) {
                    DB::table($table)->insert($chunk);
                }
            }
        });
    }

    private function categories(): void
    {
        foreach (self::CATEGORIES as $index => $name) {
            $id = $index + 1;
            $created = $this->now->subMonthsNoOverflow(30)->addDays($id);

            $this->rows['blog_post_categories'][] = [
                'id' => $id,
                'name' => $name,
                'slug' => Str::slug($name),
                'description' => '<p>'.$this->faker->sentence(12).'</p>',
                'is_visible' => ! in_array($id, self::HIDDEN_CATEGORIES, true),
                'seo_title' => null,
                'seo_description' => null,
                'created_at' => $this->at($created),
                'updated_at' => $this->at($created->addDays($this->faker->numberBetween(0, 300))),
            ];
        }
    }

    private function authorsAndPosts(): void
    {
        $post = 0;
        $comment = self::FIRST_COMMENT - 1;
        $categories = array_flip(self::CATEGORIES);
        $draw = new ShopSeeder;

        foreach (range(1, 10) as $author) {
            $name = $this->faker->unique()->name();
            $handle = Str::lower(Str::replace(' ', '', $name));
            $created = $this->now->subMonthsNoOverflow(28)->addDays($author * 3);

            $this->rows['blog_authors'][] = [
                'id' => $author,
                'name' => $name,
                'email' => Str::slug($name, '.').'@example.com',
                'photo' => null,
                'bio' => '<p>'.$this->faker->paragraph().'</p>',
                'github_handle' => $author === self::AUTHOR_WITHOUT_HANDLES ? null : $handle,
                'twitter_handle' => $author === self::AUTHOR_WITHOUT_HANDLES || $author % 4 === 0 ? null : $handle.'_writes',
                'created_at' => $this->at($created),
                'updated_at' => $this->at($created),
            ];

            foreach (range(1, $this->faker->numberBetween(5, 12)) as $ignored) {
                $id = ++$post;
                [$title, $category, $opening] = self::TOPICS[$id === self::CSS_POST ? 0 : $this->faker->numberBetween(0, count(self::TOPICS) - 1)];
                $published = match (true) {
                    $id === self::CSS_POST => $this->now->subDays(12),
                    $id === self::DRAFT_POST => null,
                    default => $this->faker->boolean(80) ? $this->publishingDate() : null,
                };
                $categorised = $id !== self::UNCATEGORISED_POST && ($id === self::CSS_POST || $this->faker->boolean(85));
                $created = ($published ?? $this->now->subDays($this->faker->numberBetween(1, 150)))->subDays($this->faker->numberBetween(1, 20))->setTime(9, 0);
                $image = self::IMAGES_DIRECTORY."/{$id}.jpg";
                Storage::disk('public')->put($image, $draw->drawImage($title, '#6366f1', $id % 4));
                $tags = $this->faker->randomElements(self::TAGS, $this->faker->numberBetween(2, 5));

                $this->rows['blog_posts'][] = [
                    'id' => $id,
                    'author_id' => $author,
                    'post_category_id' => $categorised ? $categories[$category] + 1 : null,
                    'title' => $title,
                    'slug' => Str::slug($title).'-'.$id,
                    'content' => $this->content($opening),
                    'published_at' => $published?->toDateString(),
                    'tags' => json_encode($id === self::CSS_POST ? ['CSS', 'Design Patterns'] : array_values($tags)),
                    'image' => $image,
                    'seo_title' => null,
                    'seo_description' => null,
                    'created_at' => $this->at($created),
                    'updated_at' => $this->at($created),
                ];

                foreach (range(1, $this->faker->numberBetween(5, 10)) as $ignoredToo) {
                    $at = $this->at(min($created->addDays($this->faker->numberBetween(1, 60)), $this->now));

                    $this->rows['comments'][] = [
                        'id' => ++$comment,
                        'customer_id' => $this->faker->numberBetween(4, 1000),
                        'commentable_type' => Post::class,
                        'commentable_id' => $id,
                        'title' => rtrim($this->faker->sentence($this->faker->numberBetween(3, 6)), '.'),
                        'content' => '<p>'.$this->faker->paragraph().'</p>',
                        'is_visible' => $this->faker->boolean(85),
                        'created_at' => $at,
                        'updated_at' => $at,
                    ];
                }
            }
        }
    }

    /** The demo's cadence: monthly weights over 24 months, sparse at first, then growing. */
    private function publishingDate(): CarbonImmutable
    {
        $weights = [2, 1, 3, 2, 4, 5, 3, 6, 4, 5, 7, 3, 8, 6, 10, 12, 14, 18, 20, 16, 22, 15, 25, 10];
        $pick = $this->faker->numberBetween(1, array_sum($weights));

        foreach ($weights as $index => $weight) {
            $pick -= $weight;

            if ($pick <= 0) {
                $start = $this->now->subMonthsNoOverflow(23 - $index)->startOfMonth();

                return $start->addDays($this->faker->numberBetween(0, (int) min($start->daysInMonth - 1, $start->diffInDays($this->now))));
            }
        }

        return $this->now;
    }

    private function content(string $opening): string
    {
        $points = implode('', array_map(fn (string $point): string => "<li>{$point}</li>", array_map(fn (): string => rtrim($this->faker->sentence(6), '.'), range(1, 3))));

        return "<h2>Why it matters</h2><p>{$opening}</p><h3>In practice</h3><p>{$this->faker->paragraph(4)}</p><ul>{$points}</ul><blockquote><p>{$this->faker->sentence(10)}</p></blockquote><p>{$this->faker->paragraph(3)}</p>";
    }

    private function at(CarbonImmutable $at): string
    {
        return $at->format('Y-m-d H:i:s');
    }
}
