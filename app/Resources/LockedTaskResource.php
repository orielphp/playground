<?php

namespace App\Resources;

use App\Http\Requests\UpdateLockedTaskAssignmentRequest;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Oriel\Oriel\Resources\Pages\CreateRecord;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\MorphToSelect;
use Oriel\Oriel\Schema\Components\Fields\MorphToSelect\Type;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

/**
 * TaskResource's picker with its type half, a plain searchable select, locked on edit: the kind
 * cannot be changed once chosen, so the record selector's search takes its type from the record's
 * stored one. The create page leaves the kind selector open. The create page exists only to show
 * that open state; it is not submitted.
 */
class LockedTaskResource extends Resource
{
    protected static ?string $model = Task::class;

    // TaskResource is the tasks entry; this one is reached from its own demo links.
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $storeRequest = UpdateLockedTaskAssignmentRequest::class;

    protected static ?string $updateRequest = UpdateLockedTaskAssignmentRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([
            MorphToSelect::make('assignable')
                ->label('Assigned to')
                ->searchable()
                ->modifyTypeSelectUsing(fn (Select $select): Select => $select->disabledOn('edit'))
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
        return ['index' => ListRecords::class, 'create' => CreateRecord::class, 'edit' => EditRecord::class];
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
