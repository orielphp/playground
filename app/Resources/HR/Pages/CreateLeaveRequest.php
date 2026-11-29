<?php

namespace App\Resources\HR\Pages;

use App\Resources\HR\LeaveRequestResource;
use Oriel\Oriel\Resources\Pages\CreateRecord;

/** The demo's CreateLeaveRequest: the days are the span, counted on the server whatever the browser sent. */
class CreateLeaveRequest extends CreateRecord
{
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return [...$data, 'days_requested' => LeaveRequestResource::days($data['start_date'] ?? null, $data['end_date'] ?? null) ?? $data['days_requested']];
    }
}
