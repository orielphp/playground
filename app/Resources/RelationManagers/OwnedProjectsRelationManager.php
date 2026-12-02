<?php

namespace App\Resources\RelationManagers;

use App\Http\Requests\StoreProjectRequest;
use App\Http\Requests\UpdateProjectRequest;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\TrashedFilter;

/**
 * A user's owned projects, the playground's one relation manager over a model that soft deletes.
 * It opts into resolving a trashed child, so the restore and force delete routes reach one, and
 * only through its own owner. A user has no Edit page, so a write returns to the manager's own page.
 */
class OwnedProjectsRelationManager extends RelationManager
{
    protected static string $relationship = 'ownedProjects';

    protected static bool $writableOnAnyPage = true;

    protected static ?string $storeRequest = StoreProjectRequest::class;

    protected static ?string $updateRequest = UpdateProjectRequest::class;

    protected static ?string $modelLabel = 'project';

    public function table(Table $table): Table
    {
        $owned = static::for($this->getOwnerRecord());

        return $table
            ->columns([
                TextColumn::make('name')->label('Project'),
                TextColumn::make('status')->badge(),
            ])
            ->filters([TrashedFilter::make()])
            ->recordActions([
                ...static::isReadOnly() ? [] : [DeleteAction::make()->action($owned->getUrl('destroy'))],
                $owned->restoreAction(),
                $owned->forceDeleteAction(),
            ])
            ->toolbarActions([
                $owned->restoreBulkAction(),
                $owned->forceDeleteBulkAction(),
            ]);
    }

    /** @return list<class-string<Scope<covariant Model>>> */
    protected static function recordRouteBindingWithoutScopes(): array
    {
        return [SoftDeletingScope::class];
    }

    public static function getRedirectUrl(string $resource, Model $parent): string
    {
        return route('oriel-owned-projects', ['user' => $parent->getKey()], absolute: false);
    }
}
