<?php

namespace App\Pages;

use App\Models\Task;
use App\Tables\ProjectsPickerTable;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\ModalTableSelect;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;

class OrielTableSelectPage extends Page
{
    protected static ?string $title = 'Oriel Table Select';

    /**
     * v5's ModalTableSelect: a task's project, picked from a table of projects in the field's own
     * slide-over rather than a dropdown.
     *
     * @return array<Component>
     */
    protected function content(): array
    {
        $task = self::task();

        return [
            Section::make($task->title)
                ->description('Move this task to another project')
                ->aside([
                    Text::make('The picker opens a searchable, filterable table of projects. Its records load when it opens, and its searches and pages never touch the address bar.'),
                ])
                ->schema([self::form($task)->fill($task->attributesToArray())]),
        ];
    }

    /** The one declaration the page draws and the request validates. */
    public static function form(Task $task): Form
    {
        return Form::make(route('oriel-table-select.store', absolute: false))
            ->submitLabel('Save task')
            ->record($task)
            ->schema([
                ModalTableSelect::make('project_id')
                    ->label('Project')
                    ->placeholder('No project')
                    ->relationship('project', 'name')
                    ->tableConfiguration(ProjectsPickerTable::class)
                    ->required(),
            ])
            ->model(Task::class);
    }

    /** The demo's task: the flagship's first, so the page and its controller agree. */
    public static function task(): Task
    {
        return Task::query()->orderBy('id')->firstOrFail();
    }
}
