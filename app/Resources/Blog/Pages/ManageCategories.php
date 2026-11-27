<?php

namespace App\Resources\Blog\Pages;

use App\Imports\Blog\CategoryImporter;
use App\Resources\Blog\CategoryResource;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ImportAction;

/** The demo's ManageCategories: Import, then "New post category" opening the create modal. */
class ManageCategories extends ListRecords
{
    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            ImportAction::make()->importer(CategoryImporter::class),
            ...(CategoryResource::canWrite('create') ? [CategoryResource::createAction()] : []),
        ];
    }

    /**
     * v5's ManageRecords draws no breadcrumbs.
     *
     * @return array<int|string, string>
     */
    public function getBreadcrumbs(): array
    {
        return [];
    }
}
