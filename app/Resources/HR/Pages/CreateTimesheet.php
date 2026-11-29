<?php

namespace App\Resources\HR\Pages;

use App\Resources\HR\TimesheetResource;
use Oriel\Oriel\Resources\Pages\CreateRecord;

/** The demo's CreateTimesheet: the cost is the hours at the rate, whatever the browser sent. */
class CreateTimesheet extends CreateRecord
{
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return [...$data, 'total_cost' => TimesheetResource::totalCost($data['hours'] ?? 0, $data['hourly_rate'] ?? 0)];
    }
}
