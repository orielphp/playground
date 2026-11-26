<?php

namespace App\Resources\Shop\Pages;

use App\Exports\Shop\BrandExporter;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ExportAction;

/** The demo's ListBrands: Export before Create in the header. */
class ListBrands extends ListRecords
{
    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [ExportAction::make()->exporter(BrandExporter::class), ...parent::getHeaderActions()];
    }
}
