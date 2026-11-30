<?php

namespace App\Pages;

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;

class OrielLockedTasksPage extends Page
{
    protected static ?string $title = 'Oriel Locked Tasks';

    protected static ?string $navigationLabel = 'Locked tasks';

    protected static ?string $navigationIcon = 'text-cursor-input';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 200;

    /**
     * The relationship repeater's tasks again, as a list that can be reordered but not grown or
     * shrunk. The flags hold at the server here: a request that adds or drops a task is refused.
     *
     * @return array<Component>
     */
    protected function content(): array
    {
        $project = OrielRelationshipPage::project();

        return [
            Section::make($project->name)
                ->description('A fixed set of tasks, reordered with the buttons')
                ->aside([
                    Text::make('Nothing can be added or removed here, and the server refuses a submission that tries.'),
                ])
                ->schema([
                    Form::make(route('oriel-locked-tasks.store', absolute: false))
                        ->submitLabel('Save order')
                        ->schema([
                            self::repeater()->fillFromRelationship($project->tasks()->orderBy('position')->get()),
                        ]),
                ]),
        ];
    }

    /** The one declaration the page renders and the controller validates against. */
    public static function repeater(): Repeater
    {
        return Repeater::make('tasks')
            ->label('Tasks')
            ->schema([TextInput::make('title')->label('Title')->required()])
            ->relationship('tasks')
            ->orderColumn('position')
            ->reorderableWithButtons()
            ->addable(false)
            ->deletable(false);
    }
}
