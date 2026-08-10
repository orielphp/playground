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
     * A stable, searchable set of demo projects for the ADR-0029 resource
     * screens. Feature tests never touch this seeder; they build their own
     * state with RefreshDatabase and the factory.
     */
    public function run(): void
    {
        $faker = app(Generator::class);
        $faker->seed(2029);

        // The owner is deliberately a late user, outside the optionsLimit(5)
        // preload, so the edit page demonstrates the ADR-0031 D5 edit-value
        // whereIn fallback on real data.
        $flagship = Project::factory()->create([
            'name' => 'Wire protocol v2',
            'status' => 'active',
            // ADR-0057's demo body. Deliberately exercises every part of the
            // display path at once: a heading, an alignment CLASS (never an
            // inline style), a table, a list, a relative internal link, and an
            // image that carries an alt. It is stored exactly as the editor
            // emits it, and sanitized where it is read.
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
            // Fixed so the visual review reads a stable footer, and white so the
            // ADR-0034 swatch ring is visible on the light table.
            'budget' => 48000,
            'colour' => '#ffffff',
            // The ADR-0036 entry types that shipped with nothing to read. An
            // associative bag feeds KeyValueEntry; the list of rows feeds
            // RepeatableEntry.
            // One JSON column feeds BOTH entry types through dot paths: the
            // associative bag under meta is the KeyValueEntry, the list under
            // items is the RepeatableEntry.
            'checklist' => [
                'meta' => ['Owner' => 'Platform team', 'Review' => 'Fortnightly', 'Risk' => 'Medium'],
                'items' => [
                    ['label' => 'Draft the protocol delta', 'state' => 'Done'],
                    ['label' => 'Land the renderer adapters', 'state' => 'In progress'],
                    ['label' => 'Write the migration guide', 'state' => 'Not started'],
                ],
            ],
        ]);

        // The ADR-0037 relation-manager demo lives on this project: enough
        // tasks to page at the table's default size, so the nested pagination
        // the browser suite drives is real rather than a single page.
        $flagshipTasks = Task::factory()->count(14)->create(['project_id' => $flagship->id]);

        // ADR-0055 D6: the reorder sequence, stamped in TENS rather than 1..N.
        // The gaps are the demo. Posture seven permutes the values the claimed
        // rows already hold, so after a filtered drag the surviving positions are
        // still 10, 20, 30 in a new assignment; had the seed been 1..N the
        // permutation would be indistinguishable from v5's renumbering, and the
        // browser pin that reads the DB would pass on either.
        foreach ($flagshipTasks->values() as $index => $task) {
            $task->forceFill(['position' => ($index + 1) * 10])->save();
        }

        // The ADR-0047 BelongsToMany demo: three named, stable users attached
        // as collaborators with distinct roles. Ada, Grace, and Alan are the
        // ADR-0030 fixed accounts UserSeeder always creates first, so their
        // ids and names are deterministic across runs. Olive Owner (also
        // fixed) and every generated user are left unattached, so the
        // picker's exclusion has a real positive control: Olive is the named,
        // searchable, stable one to assert on.
        $collaborators = User::query()
            ->whereIn('email', ['ada@example.com', 'grace@example.com', 'alan@example.com'])
            ->get()
            ->keyBy('email');

        $flagship->collaborators()->attach([
            $collaborators['ada@example.com']->id => ['role' => 'editor'],
            $collaborators['grace@example.com']->id => ['role' => 'viewer'],
            $collaborators['alan@example.com']->id => ['role' => 'owner'],
        ]);

        // The ADR-0047 MorphToMany demo: five labels, two attached to the
        // flagship project with a note, and the rest left free for the
        // picker to offer. 'Research' is attached to a Task instead of any
        // Project (a DIFFERENT parent AND a different morph type), which is
        // the picker's morph-type exclusion demo: it must still be offered
        // to the project even though it is already "taken" on the labelables
        // table.
        $labels = collect(['Backend', 'Frontend', 'Design', 'Urgent', 'Research'])
            ->mapWithKeys(fn (string $name): array => [$name => Label::create(['name' => $name])]);

        $flagship->labels()->attach([
            $labels['Backend']->id => ['note' => 'Core wire protocol work'],
            $labels['Urgent']->id => ['note' => 'Blocks the next release'],
        ]);

        DB::table('labelables')->insert([
            'label_id' => $labels['Research']->id,
            'labelable_id' => $flagshipTasks->first()->id,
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

        // The second project's tasks are stamped too, and their positions
        // OVERLAP the flagship's on purpose: a sequence is scoped by the table's
        // own query, so two projects sharing the numbers 10, 20, 30 is the normal
        // case rather than a collision, and a write that reached past its parent
        // would show up here.
        $auditTasks = Task::factory()->count(3)->create(['project_id' => $audit->id]);

        foreach ($auditTasks->values() as $index => $task) {
            $task->forceFill(['position' => ($index + 1) * 10])->save();
        }

        Project::factory()->count(10)->create();
    }
}
