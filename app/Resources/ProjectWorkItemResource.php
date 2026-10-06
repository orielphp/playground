<?php

namespace App\Resources;

use App\Http\Requests\StoreProjectWorkItemRequest;
use App\Http\Requests\UpdateProjectWorkItemRequest;
use App\Models\Task;
use App\Resources\Pages\EditProjectWorkItem;
use App\Resources\Pages\ViewProjectWorkItem;
use Oriel\Oriel\Resources\Pages\CreateRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\IconColumn;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

/**
 * A project's tasks as a nested resource: pages under the project's URL, every read and write
 * scoped to the project the route names. Register with the parent parameter in the prefix, since
 * ProjectResource itself is mounted at a custom prefix.
 */
class ProjectWorkItemResource extends Resource
{
    protected static ?string $model = Task::class;

    protected static ?string $slug = 'project-work-items';

    protected static ?string $parentResource = ProjectResource::class;

    protected static ?string $parentRelationship = 'tasks';

    protected static ?string $inverseRelationship = 'project';

    protected static ?string $storeRequest = StoreProjectWorkItemRequest::class;

    protected static ?string $updateRequest = UpdateProjectWorkItemRequest::class;

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $modelLabel = 'work item';

    public static function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('title')->label('Title')->placeholder('What needs doing')->required(),
            DatePicker::make('due_date')->label('Due date')->placeholder('Pick a date')->native(false),
            Toggle::make('done')->label('Done'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->query(Task::query())
            ->defaultSort('title')
            ->stackedOnMobile()
            ->columns([
                TextColumn::make('title')->sortable(),
                IconColumn::make('done')->boolean(),
                TextColumn::make('due_date')->label('Due')->date(),
            ])
            ->recordActions([
                DeleteAction::make()->action(str_replace('__KEY__', '{key}', static::routeUrl('destroy', ['record' => '__KEY__']))),
            ]);
    }

    /** @return array<string, class-string> */
    public static function getPages(): array
    {
        return [
            'index' => ListRecords::class,
            'create' => CreateRecord::class,
            'view' => ViewProjectWorkItem::class,
            'edit' => EditProjectWorkItem::class,
        ];
    }
}
