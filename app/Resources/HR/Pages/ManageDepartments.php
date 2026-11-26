<?php

namespace App\Resources\HR\Pages;

use App\Resources\HR\DepartmentResource;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Schema\Components\Action;

/** The demo's ManageDepartments: the list with "New department" opening the create modal. */
class ManageDepartments extends ListRecords
{
    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return DepartmentResource::canWrite('create') ? [DepartmentResource::createAction()] : [];
    }

    /**
     * v5's ManageRecords draws no breadcrumbs (no resource crumb, no "List").
     *
     * @return array<int|string, string>
     */
    public function getBreadcrumbs(): array
    {
        return [];
    }
}
