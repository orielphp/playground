<?php

namespace Database\Seeders;

use App\Models\Label;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Faker\Generator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ProjectSeeder extends Seeder
{
    /**
     * A stable, searchable set of demo projects for the resource screens. Feature tests never use
     * this seeder; they build their own state with RefreshDatabase and the factory.
     */
    public function run(): void
    {
        $faker = app(Generator::class);
        $faker->seed(2029);

        // The owner is a late user, outside the optionsLimit(5) preload, so the edit page
        // exercises the edit-value whereIn fallback on real data.
        $flagship = Project::factory()->create([
            'name' => 'Wire protocol v2',
            'status' => 'active',
            // A body that exercises the whole display path: a heading, an alignment class (never
            // an inline style), a table, a list, a relative internal link and an image with alt.
            // Stored as the editor emits it, sanitized where it is read.
            'body' => '<h2>Where the protocol is going</h2>'
                .'<p class="oriel-align-center">Two versions, one wire.</p>'
                .'<p>The <strong>envelope</strong> keeps its shape, and the <em>node</em> gains a discriminator. '
                .'See the <a href="/oriel-projects">project list</a> for what already speaks it.</p>'
                .'<ul><li>Additive by default</li><li>Breaking changes are an ADR</li></ul>'
                .'<table><tbody><tr><th>Version</th><th>Status</th></tr>'
                .'<tr><td>v1</td><td>Shipped</td></tr><tr><td>v2</td><td>Drafting</td></tr></tbody></table>',
            'due_date' => now()->addMonth()->format('Y-m-d'),
            'tags' => ['sdui', 'wire'],
            'stack' => ['laravel', 'vue'],
            'owner_id' => User::query()->latest('id')->value('id'),
            // Fixed so the visual review reads a stable footer, and white so the swatch ring is
            // visible on the light table.
            'budget' => 48000,
            'colour' => '#ffffff',
            // One JSON column feeds both entry types through dot paths: the associative bag under
            // meta is the KeyValueEntry, the list under items the RepeatableEntry.
            'checklist' => [
                'meta' => ['Owner' => 'Platform team', 'Review' => 'Fortnightly', 'Risk' => 'Medium'],
                'items' => [
                    ['label' => 'Draft the protocol delta', 'state' => 'Done'],
                    ['label' => 'Land the renderer adapters', 'state' => 'In progress'],
                    ['label' => 'Write the migration guide', 'state' => 'Not started'],
                ],
            ],
        ]);

        // The relation manager lives on this project: enough tasks to page at the table's default
        // size, so the nested pagination the browser suite drives is real.
        $flagshipTasks = Task::factory()->count(14)->create(['project_id' => $flagship->id]);

        // The reorder sequence, stamped in tens rather than 1..N. A permute reassigns the values
        // the claimed rows already hold, so after a filtered drag the positions are still 10, 20,
        // 30 in a new assignment; seeded 1..N, that would be indistinguishable from v5's
        // renumbering, and the browser pin reading the DB would pass on either.
        foreach ($flagshipTasks->values() as $index => $task) {
            $task->forceFill(['position' => ($index + 1) * 10])->save();
        }

        // Three stable users attached as collaborators with distinct roles: Ada, Grace and Alan
        // are the fixed accounts UserSeeder creates first, so ids and names are deterministic.
        // Olive Owner (also fixed) and every generated user stay unattached, so the picker's
        // exclusion has a named, searchable positive control.
        $collaborators = User::query()
            ->whereIn('email', ['ada@example.com', 'grace@example.com', 'alan@example.com'])
            ->get()
            ->keyBy('email')
            ->all();

        $flagship->collaborators()->attach([
            $collaborators['ada@example.com']->id => ['role' => 'editor'],
            $collaborators['grace@example.com']->id => ['role' => 'viewer'],
            $collaborators['alan@example.com']->id => ['role' => 'owner'],
        ]);

        // Five labels: two attached to the flagship with a note, the rest free to offer.
        // 'Research' is attached to a Task instead (a different parent and morph type), so the
        // picker must still offer it to the project though it is taken in `labelables`.
        $labels = collect(['Backend', 'Frontend', 'Design', 'Urgent', 'Research'])
            ->mapWithKeys(fn (string $name): array => [$name => Label::create(['name' => $name])])
            ->all();

        $flagship->labels()->attach([
            $labels['Backend']->id => ['note' => 'Core wire protocol work'],
            $labels['Urgent']->id => ['note' => 'Blocks the next release'],
        ]);

        DB::table('labelables')->insert([
            'label_id' => $labels['Research']->id,
            'labelable_id' => $flagshipTasks->firstOrFail()->id,
            'labelable_type' => Task::class,
            'note' => 'Needs a spike first',
        ]);

        // A second project with its own tasks, so the parent-scoping boundary
        // has something real to exclude rather than an empty other side.
        $audit = Project::factory()->create([
            'name' => 'Renderer audit',
            'status' => 'planned',
            'due_date' => now()->addMonths(2)->format('Y-m-d'),
            'tags' => ['vue'],
            'budget' => 12500,
            // The dark-mode twin of the white swatch above.
            'colour' => '#0a0a0a',
            'checklist' => [
                'meta' => ['Owner' => 'Design', 'Review' => 'Monthly'],
                'items' => [['label' => 'Audit the dark palette', 'state' => 'In progress']],
            ],
        ]);

        // The second project's positions overlap the flagship's on purpose: a sequence is scoped
        // by the table's own query, so two projects sharing 10, 20, 30 is normal, and a write that
        // reached past its parent would show here.
        $auditTasks = Task::factory()->count(3)->create(['project_id' => $audit->id]);

        foreach ($auditTasks->values() as $index => $task) {
            $task->forceFill(['position' => ($index + 1) * 10])->save();
        }

        Project::factory()->count(10)->create();
    }
}
