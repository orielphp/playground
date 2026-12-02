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

    protected static ?string $navigationLabel = 'Relationship repeater';

    protected static ?string $navigationIcon = 'text-cursor-input';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 200;

    /**
     * A Repeater whose items are rows of a relation. On its own page rather than beside
     * `TasksRelationManager` on the edit screen: two editors of one relation on one screen would
     * make a failure in either unattributable. They share the `position` column, one column and
     * one convention.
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
                                // The read half. The order is this page's to choose: the field
                                // takes the relation as the app hands it over rather than sorting
                                // behind the author's back.
                                ->fillFromRelationship($project->tasks()->orderBy('position')->get()),
                        ]),
                ]),
        ];
    }

    /**
     * The demo's parent, resolved by creation order so the page and its controller agree and a
     * rename cannot lose it. `Renderer audit` is the seeder's second project: three tasks make a
     * readable repeater where the flagship's fourteen would be a scrolling wall. With one project
     * only, that one.
     */
    public static function project(): Project
    {
        return Project::query()->orderBy('id')->skip(1)->first() ?? Project::query()->orderBy('id')->firstOrFail();
    }
}
