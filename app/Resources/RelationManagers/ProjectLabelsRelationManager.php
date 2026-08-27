<?php

namespace App\Resources\RelationManagers;

use App\Http\Requests\AttachLabelRequest;
use App\Models\Project;
use App\Resources\ProjectResource;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Enums\RecordActionsPosition;

/**
 * The ADR-0047 MorphToMany demo: a project's labels, attached and detached
 * without leaving the project's Edit page, each carrying a freeform `note` on
 * the pivot row.
 *
 * Named ProjectLabelsRelationManager rather than LabelsRelationManager (the class
 * name core's own RelationManagerTest uses for its fixture) so the two never
 * read as the same thing.
 *
 * No create route is demoed here, so $storeRequest and $updateRequest both
 * name AttachLabelRequest: RelationManager::routes() requires both regardless,
 * and it already validates the one pivot field either route would touch.
 */
class ProjectLabelsRelationManager extends RelationManager
{
    protected static string $relationship = 'labels';

    protected static ?string $storeRequest = AttachLabelRequest::class;

    protected static ?string $updateRequest = AttachLabelRequest::class;

    protected static ?string $attachRequest = AttachLabelRequest::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $recordLabel = 'label';

    /**
     * ADR-0061 V4: the labels picker embeds its options in the attach modal rather
     * than fetching them, because the label catalogue is small and fixed. It is the
     * eager half of the pair — the collaborators picker beside it stays lazy — so
     * "fired no request" and "failed to open" are two readings rather than one, and
     * a client that fetched for a preloaded picker breaks exactly one of them.
     */
    protected static bool $preloadRecordSelect = true;

    public function table(Table $table): Table
    {
        return $table->columns(self::columns());
    }

    /** @return list<mixed> */
    private static function columns(): array
    {
        return [
            TextColumn::make('name'),
            TextColumn::make('pivot.note')->label('Note'),
        ];
    }

    public static function editableTable(Project $parent): Table
    {
        $resource = ProjectResource::class;

        return static::getTable($parent)
            // ADR-0071 (amendment): the pivot list a table does NOT paginate. A
            // project carries a handful of labels, so a pager, a page-size
            // selector and a "showing 1 to 2 of 2" summary are three controls
            // that can never do anything. The whole bar goes as one unit, which
            // is Filament's shape too.
            ->paginated(false)
            // ADR-0071 (amendment): the actions lead the data cells rather than
            // trailing them, which is the placement that reads best on a table
            // whose rows are short — the reader is not tracking a value across
            // an empty stretch to reach its controls. The checkbox still leads,
            // which is what before-columns means and why after-cells is not on
            // offer at all.
            ->recordActionsPosition(RecordActionsPosition::BeforeColumns)
            ->headerActions([
                static::attachAction($resource, $parent, [
                    TextInput::make('note')->label('Note')->placeholder('Why this label applies'),
                ]),
            ])
            // ADR-0071: a house style for every UNGROUPED row action, applied
            // where they are declared. link() is what Filament's own
            // pushRecordActions() applies by default, so this is the same
            // decision stated rather than inherited.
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
