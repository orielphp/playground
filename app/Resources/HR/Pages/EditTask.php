<?php

namespace App\Resources\HR\Pages;

use App\Resources\HR\TaskResource;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Schema\Components\Action;

/** The demo's EditTask: Delete in the header. */
class EditTask extends EditRecord
{
    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [TaskResource::deleteAction()->action(TaskResource::routeUrl('destroy', ['record' => $this->getRecord()]))->modalIcon('trash-2')];
    }
}
