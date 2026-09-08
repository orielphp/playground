<?php

namespace App\Resources\RelationManagers;

use App\Http\Requests\AttachCollaboratorRequest;
use App\Http\Requests\UpdateCollaboratorRequest;
use App\Models\Project;
use App\Resources\ProjectResource;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Enums\Alignment;

/**
 * The ADR-0047 BelongsToMany demo: a project's collaborators, attached and
 * detached without leaving the project's Edit page, each carrying a `role` on
 * the pivot row.
 *
 * There is no create route demoed here — a User only ever joins a project
 * through attach() — so $storeRequest and $updateRequest both name
 * UpdateCollaboratorRequest: RelationManager::routes() requires both to be
 * declared regardless, and the two validate the same single pivot field
 * anyway.
 */
class CollaboratorsRelationManager extends RelationManager
{
    protected static string $relationship = 'collaborators';

    protected static ?string $storeRequest = UpdateCollaboratorRequest::class;

    protected static ?string $updateRequest = UpdateCollaboratorRequest::class;

    protected static ?string $attachRequest = AttachCollaboratorRequest::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $recordLabel = 'collaborator';

    /**
     * ADR-0061 V4: the picker searches a name OR an email, where it used to search
     * the record title attribute alone. The staging is deliberate — "alan@" is in
     * Alan Turing's email and in nobody's name, so a picker that fell back to the
     * title attribute answers nothing for it, and one that searched the WRONG
     * declared column answers the wrong person.
     *
     * @var list<string>|null
     */
    protected static ?array $recordSelectSearchColumns = ['name', 'email'];

    public function table(Table $table): Table
    {
        return $table->columns(self::columns());
    }

    /** @return list<mixed> */
    private static function columns(): array
    {
        return [
            TextColumn::make('name'),
            TextColumn::make('email'),
            TextColumn::make('pivot.role')->label('Role')->badge(),
        ];
    }

    /**
     * The role options, shared by the attach select and the pivot edit select.
     *
     * @return array<string, string>
     */
    private static function roleOptions(): array
    {
        return ['editor' => 'Editor', 'viewer' => 'Viewer', 'owner' => 'Owner'];
    }

    /**
     * The editable variant: attach through a header action, edit the pivot
     * role per row, detach singly or in bulk. Mirrors
     * TasksRelationManager::editableTable's shape.
     */
    public static function editableTable(Project $parent): Table
    {
        $resource = ProjectResource::class;

        return static::getTable($parent)
            // ADR-0071 (amendment): a bound on how many collaborators one bulk
            // detach may claim. The cap is enforced in THREE places and the
            // client is only the first of them: the checkbox refuses the click,
            // and both server-side resolution paths refuse a request that got
            // past it. Unlike Filament's, the refused checkbox says why.
            ->maxSelectableRecords(2)
            ->headerActions([
                static::attachAction($resource, $parent, [
                    Select::make('role')->label('Role')->options(self::roleOptions()),
                ]),
            ])
            // ADR-0071 (amendment 2): v5 exposes the actions' ALIGNMENT
            // separately from their position rather than deriving one from the
            // other, and this is the case that setter exists for. A trailing
            // actions cell declares no width, so it takes its share of the
            // table's leftover track and the buttons end at the table's edge —
            // which is invisible until you look for it, and is the geometry the
            // paired trailing-cell shrink is about. Centring them is a
            // deliberate choice this table can now state rather than inherit.
            ->recordActionsAlignment(Alignment::Center)
            ->recordActions([
                Action::make('Edit role')
                    ->action(static::getUrl($resource, 'update', $parent))
                    ->method('put')
                    ->modalHeading('Edit role')
                    ->modalSubmitActionLabel('Save changes')
                    ->prefill()
                    ->schema([Select::make('role')->label('Role')->options(self::roleOptions())]),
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
