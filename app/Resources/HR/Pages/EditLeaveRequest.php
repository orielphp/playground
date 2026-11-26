<?php

namespace App\Resources\HR\Pages;

use App\Resources\HR\LeaveRequestResource;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Schema\Components\Action;

/** The demo's EditLeaveRequest: View and Delete in the header. */
class EditLeaveRequest extends EditRecord
{
    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        $record = ['record' => $this->getRecord()];

        return [
            Action::make('View')->key('view')->color('gray')->url(LeaveRequestResource::getUrl('view', $record)),
            LeaveRequestResource::deleteAction()->action(LeaveRequestResource::routeUrl('destroy', $record))->modalIcon('trash-2'),
        ];
    }
}
