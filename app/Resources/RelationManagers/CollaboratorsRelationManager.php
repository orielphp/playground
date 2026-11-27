<?php

namespace App\Resources\RelationManagers;

use App\Http\Requests\AttachCollaboratorRequest;
use App\Http\Requests\UpdateCollaboratorRequest;
use App\Models\Project;
use App\Resources\ProjectResource;
use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Schema\Columns\Column;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Enums\Alignment;
use Override;

/**
 * A project's collaborators, attached and detached from the project's Edit page, each with a pivot
 * `role`. A User only joins through attach(), so the store route is left out and only the pivot
 * edit's $updateRequest is named.
 */
class CollaboratorsRelationManager extends RelationManager
{
    protected static string $relationship = 'collaborators';

    protected static ?string $updateRequest = UpdateCollaboratorRequest::class;

    protected static ?string $attachRequest = AttachCollaboratorRequest::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $modelLabel = 'collaborator';

    /**
     * The picker searches a name or an email. "alan@" is in Alan Turing's email and nobody's name,
     * so a picker that fell back to the title attribute answers nothing, and one searching the
     * wrong column answers the wrong person.
     *
     * @var list<string>|null
     */
    protected static ?array $recordSelectSearchColumns = ['name', 'email'];

    public function table(Table $table): Table
    {
        return $table->columns(self::columns());
    }

    /** @return list<Column> */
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

    /** The edit page draws this table, and the prefill read finds the edit modal on it. */
    #[Override]
    public static function getDeclaredTable(Model $parent): Table
    {
        return $parent instanceof Project ? static::editableTable($parent) : static::getTable($parent);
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
            // A bound on how many collaborators one bulk detach may claim, enforced in three
            // places: the checkbox refuses the click, and both server-side resolution paths refuse
            // a request that got past it. Unlike Filament's, the refused checkbox says why.
            ->maxSelectableRecords(2)
            ->headerActions([
                static::attachAction($resource, $parent, [
                    Select::make('role')->label('Role')->options(self::roleOptions()),
                ]),
            ])
            // v5 sets the actions' alignment apart from their position. A trailing actions cell
            // declares no width, so it takes the leftover track and the buttons end at the table's
            // edge; centring them is a choice this table states.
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
