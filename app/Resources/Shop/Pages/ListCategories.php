<?php

namespace App\Resources\Shop\Pages;

use App\Imports\Shop\CategoryImporter;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ImportAction;

/** The demo's ListCategories: Import before Create in the header. */
class ListCategories extends ListRecords
{
    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [ImportAction::make()->importer(CategoryImporter::class), ...parent::getHeaderActions()];
    }
}
