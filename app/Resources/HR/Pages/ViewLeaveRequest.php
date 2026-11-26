<?php

namespace App\Resources\HR\Pages;

use App\Resources\HR\LeaveRequestResource;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Schema\Components\Action;

/** The demo's ViewLeaveRequest: Approve and Reject on a pending request, then Edit. */
class ViewLeaveRequest extends ViewRecord
{
    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        $key = $this->getRecord()->getKey();

        return [
            LeaveRequestResource::approveAction("/hr/leave-requests/{$key}/approve"),
            LeaveRequestResource::rejectAction("/hr/leave-requests/{$key}/reject"),
            ...parent::getHeaderActions(),
        ];
    }
}
