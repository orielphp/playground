<?php

namespace App\Resources\HR\Pages;

use App\Resources\HR\TimesheetResource;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Schema\Components\Action;

/** The demo's EditTimesheet: Delete in the header, and the cost derived on the server. */
class EditTimesheet extends EditRecord
{
    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [TimesheetResource::deleteAction()->action(TimesheetResource::routeUrl('destroy', ['record' => $this->getRecord()]))];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return [...$data, 'total_cost' => TimesheetResource::totalCost($data['hours'] ?? 0, $data['hourly_rate'] ?? 0)];
    }
}
