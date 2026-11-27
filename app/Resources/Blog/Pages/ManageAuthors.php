<?php

namespace App\Resources\Blog\Pages;

use App\Exports\Blog\AuthorExporter;
use App\Resources\Blog\AuthorResource;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ExportAction;

/** The demo's ManageAuthors: Export, then "New author" opening the create modal. */
class ManageAuthors extends ListRecords
{
    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            ExportAction::make()->exporter(AuthorExporter::class),
            ...(AuthorResource::canWrite('create') ? [AuthorResource::createAction()] : []),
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
