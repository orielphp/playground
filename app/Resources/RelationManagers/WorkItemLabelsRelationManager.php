<?php

namespace App\Resources\RelationManagers;

use App\Http\Requests\AttachLabelRequest;
use App\Http\Requests\StoreProjectLabelRequest;
use App\Models\Task;
use App\Resources\ProjectWorkItemResource;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Table;

/**
 * A work item's labels, managed from the work item's own Edit page. The owner is a nested child,
 * so every route sits under the project it belongs to and asks the project first.
 */
class WorkItemLabelsRelationManager extends RelationManager
{
    protected static string $relationship = 'labels';

    protected static ?string $storeRequest = StoreProjectLabelRequest::class;

    protected static ?string $updateRequest = AttachLabelRequest::class;

    protected static ?string $attachRequest = AttachLabelRequest::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $recordLabel = 'label';

    protected static bool $preloadRecordSelect = true;

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name'),
            TextColumn::make('pivot.note')->label('Note'),
        ]);
    }

    public static function editableTable(Task $parent): Table
    {
        $resource = ProjectWorkItemResource::class;

        return static::getTable($parent)
            ->paginated(false)
            ->headerActions([
                static::attachAction($resource, $parent, [
                    TextInput::make('note')->label('Note')->placeholder('Why this label applies'),
                ], another: false),
            ])
            ->recordActions([
                static::detachAction($resource, $parent),
            ]);
    }
}
