<?php

namespace App\Resources\HR\Pages;

use App\Resources\HR\LeaveRequestResource;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Schema\Components\Action;

/** The demo's EditLeaveRequest: View and Delete in the header, and the days counted on the server. */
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
            LeaveRequestResource::deleteAction()->action(LeaveRequestResource::routeUrl('destroy', $record)),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return [...$data, 'days_requested' => LeaveRequestResource::days($data['start_date'] ?? null, $data['end_date'] ?? null) ?? $data['days_requested']];
    }
}
