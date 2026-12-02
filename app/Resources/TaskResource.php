<?php

namespace App\Resources;

use App\Http\Requests\UpdateTaskAssignmentRequest;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\MorphToSelect;
use Oriel\Oriel\Schema\Components\Fields\MorphToSelect\Type;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

/**
 * The polymorphic picker with a type searched on the server. People are many, so the Person type
 * names a title attribute and its records are searched through this resource's options route as
 * the reader types; teams are few, so the Team type embeds them. The aliases are the two class
 * names, since the app registers no morph map, and the route resolves the reader's choice against
 * exactly those two.
 */
class TaskResource extends Resource
{
    protected static ?string $model = Task::class;

    protected static ?string $navigationIcon = 'list-checks';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 100;

    protected static ?string $updateRequest = UpdateTaskAssignmentRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([
            MorphToSelect::make('assignable')
                ->label('Assigned to')
                // Two kinds read better as a row of buttons; the record half stays a select.
                ->typeSelectToggleButtons()
                ->searchable()
                ->types([
                    Type::make(User::class)
                        ->label('Person')
                        ->titleAttribute('name')
                        ->searchColumns(['name', 'email'])
                        ->modifyOptionsQueryUsing(fn (Builder $query): Builder => $query->where('demo', true)),
                    Type::make(Team::class)
                        ->label('Team')
                        ->options(Team::query()->orderBy('name')->pluck('name', 'id')->all()),
                ]),
        ]);
    }

    /** @return array<string, class-string> */
    public static function getPages(): array
    {
        return ['index' => ListRecords::class, 'edit' => EditRecord::class];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->query(Task::query())
            ->recordTitleAttribute('title')
            ->columns([TextColumn::make('title')->searchable()])
            ->recordUrl(fn (Task $record): string => static::getUrl('edit', ['record' => $record->getKey()]));
    }
}
