<?php

namespace App\Resources\RelationManagers;

use App\Http\Requests\AttachLabelRequest;
use App\Http\Requests\StoreProjectLabelRequest;
use App\Models\Project;
use App\Resources\ProjectResource;
use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Schema\Columns\Column;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Enums\RecordActionsPosition;
use Override;

/**
 * A project's labels, attached and detached from the Edit page, each with a freeform pivot `note`.
 * Named apart from core's LabelsRelationManager test fixture so the two never read as one. A new
 * label is created from the page too, its pivot `note` written with the attachment, so
 * $storeRequest validates the label's name beside the note; $updateRequest names AttachLabelRequest,
 * which validates the one pivot field.
 */
class ProjectLabelsRelationManager extends RelationManager
{
    protected static string $relationship = 'labels';

    protected static ?string $storeRequest = StoreProjectLabelRequest::class;

    protected static ?string $updateRequest = AttachLabelRequest::class;

    protected static ?string $attachRequest = AttachLabelRequest::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $modelLabel = 'label';

    /**
     * This picker embeds its options in the attach modal because the label catalogue is small and
     * fixed; the collaborators picker stays lazy. So "fired no request" and "failed to open" are
     * separate readings, and a client that fetched for a preloaded picker breaks exactly one.
     */
    protected static bool $preloadRecordSelect = true;

    public function table(Table $table): Table
    {
        return $table->columns(self::columns());
    }

    /** @return list<Column> */
    private static function columns(): array
    {
        return [
            TextColumn::make('name'),
            TextColumn::make('pivot.note')->label('Note'),
        ];
    }

    /** The edit page draws this table, and the prefill read finds the edit modal on it. */
    #[Override]
    public static function getDeclaredTable(Model $parent): Table
    {
        return $parent instanceof Project ? static::editableTable($parent) : static::getTable($parent);
    }

    public static function editableTable(Project $parent): Table
    {
        $resource = ProjectResource::class;

        return static::getTable($parent)
            // A pivot list with no pagination: a project has a handful of labels, so a pager,
            // page-size selector and summary could never do anything. The whole bar goes as one
            // unit, as in Filament.
            ->paginated(false)
            // The actions lead the data cells, which reads best on short rows. The checkbox still
            // leads, which is what before-columns means.
            ->recordActionsPosition(RecordActionsPosition::BeforeColumns)
            ->headerActions([
                // One label at a time, each with its own note, so the modal draws no "attach
                // another" button: v5 draws it by default and attachAnother(false) hides it.
                static::attachAction($resource, $parent, [
                    TextInput::make('note')->label('Note')->placeholder('Why this label applies'),
                ], another: false),
                // The create form carries the pivot field beside the label's own, and the store
                // route splits them: the name makes the label, the note rides its attachment.
                Action::make('New label')
                    ->action(static::getUrl($resource, 'store', $parent))
                    ->modalHeading('New label')
                    ->modalSubmitActionLabel('Create label')
                    ->schema([
                        TextInput::make('name')->label('Name')->required(),
                        TextInput::make('note')->label('Note')->placeholder('Why this label applies'),
                    ]),
            ])
            // A house style for every ungrouped row action. link() is what Filament's
            // pushRecordActions() applies by default, stated here rather than inherited.
            ->modifyUngroupedRecordActionsUsing(static fn (Action $action) => $action->link())
            ->recordActions([
                Action::make('Edit note')
                    ->action(static::getUrl($resource, 'update', $parent))
                    ->method('put')
                    ->modalHeading('Edit note')
                    ->modalSubmitActionLabel('Save changes')
                    ->prefill()
                    ->schema([TextInput::make('note')->label('Note')->placeholder('Why this label applies')]),
                static::detachAction($resource, $parent),
            ])
            ->toolbarActions([
                static::detachBulkAction($resource, $parent),
            ]);
    }

    /** The read-only variant for the View page: no actions declared. */
    public static function readOnlyTable(Project $parent): Table
    {
        return static::getTable($parent);
    }
}
