<?php

namespace App\Resources\Blog\Pages;

use App\Exports\Blog\AuthorExporter;
use Oriel\Oriel\Resources\Pages\ManageRecords;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\CreateAction;
use Oriel\Oriel\Schema\Components\ExportAction;
use Oriel\Oriel\Schema\Enums\Width;

/** The demo's ManageAuthors: Export, then "New author" opening the create modal. */
class ManageAuthors extends ManageRecords
{
    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            ExportAction::make()->exporter(AuthorExporter::class),
            CreateAction::make()->modalWidth(Width::FourExtraLarge),
        ];
    }
}
