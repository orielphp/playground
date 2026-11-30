<?php

namespace App\Resources\HR\Pages;

use Oriel\Oriel\Resources\Pages\ManageRecords;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\CreateAction;
use Oriel\Oriel\Schema\Enums\Width;

/** The demo's ManageDepartments: the list with "New department" opening the create modal. */
class ManageDepartments extends ManageRecords
{
    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->modalWidth(Width::FourExtraLarge)];
    }
}
