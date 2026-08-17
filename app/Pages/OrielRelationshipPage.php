<?php

namespace App\Pages;

use App\Models\Project;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;

class OrielRelationshipPage extends Page
{
    protected static ?string $title = 'Oriel Relationship Repeater';

    /**
     * ADR-0067: a Repeater whose items ARE rows of a relation.
     *
     * IT SITS ON ITS OWN PAGE rather than beside `TasksRelationManager` on the
     * project edit screen, and that is a decision rather than convenience. Both
     * edit the same children, and two editors of one relation on one screen is a
     * demo nobody can read: a failure in either could not be attributed. They do
     * still share the physical `position` column, which is the interplay worth
     * having — one column, one convention, the ADR-0055 permutation.
     *
     * @return array<Component>
     */
    protected function content(): array
    {
        $project = self::project();

        return [
            Section::make($project->name)
                ->description('The tasks of one project, edited as repeater rows')
                ->aside([
                    Text::make('Each row carries the key of the task it stands for. Adding a row creates a task, removing one deletes it, and dragging rows rewrites the same position column the relation manager\'s own drag handle writes.'),
                ])
                ->schema([
                    Form::make(route('oriel-relationship.store', absolute: false))
                        ->submitLabel('Save tasks')
                        ->schema([
                            Repeater::make('tasks')
                                ->label('Tasks')
                                ->schema([
                                    TextInput::make('title')->label('Title')->required(),
                                ])
                                ->relationship('tasks')
                                ->orderColumn('position')
                                ->reorderable()
                                ->cloneable()
                                ->addActionLabel('Add task')
                                // The read half. The ORDER is this page's to
                                // choose: the field takes the relation as the
                                // app hands it over rather than sorting behind
                                // the author's back (ADR-0067 D4).
                                ->fillFromRelationship($project->tasks()->orderBy('position')->get()),
                        ]),
                ]),
        ];
    }

    /**
     * The demo's parent, resolved by name so the page and its controller cannot
     * disagree about which project they are editing.
     *
     * `Renderer audit` is the seeder's SECOND project, chosen because its three
     * tasks are a readable repeater where the flagship's fourteen would be a
     * scrolling wall, and because the flagship is what the relation-manager
     * demos already drive.
     */
    public static function project(): Project
    {
        return Project::where('name', 'Renderer audit')->firstOrFail();
    }
}
