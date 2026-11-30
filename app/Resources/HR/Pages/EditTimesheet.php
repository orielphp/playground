<?php

namespace App\Resources\HR\Pages;

use App\Resources\HR\TimesheetResource;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\DeleteAction;

/** The demo's EditTimesheet: Delete in the header, and the cost derived on the server. */
class EditTimesheet extends EditRecord
{
    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return [...$data, 'total_cost' => TimesheetResource::totalCost($data['hours'] ?? 0, $data['hourly_rate'] ?? 0)];
    }
}
