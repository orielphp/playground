<?php

namespace App\Resources\Blog\Pages;

use App\Imports\Blog\CategoryImporter;
use Oriel\Oriel\Resources\Pages\ManageRecords;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\CreateAction;
use Oriel\Oriel\Schema\Components\ImportAction;
use Oriel\Oriel\Schema\Enums\Width;

/** The demo's ManageCategories: Import, then "New post category" opening the create modal. */
class ManageCategories extends ManageRecords
{
    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            ImportAction::make()->importer(CategoryImporter::class),
            CreateAction::make()->modalWidth(Width::FourExtraLarge),
        ];
    }
}
