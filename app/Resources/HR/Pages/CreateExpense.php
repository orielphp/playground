<?php

namespace App\Resources\HR\Pages;

use App\Enums\HR\ExpenseStatus;
use App\Resources\HR\ExpenseResource;
use Oriel\Oriel\Resources\Pages\CreateRecord;

/** The demo's CreateExpense: a new expense starts as a draft. */
class CreateExpense extends CreateRecord
{
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return [...ExpenseResource::savedData($data), 'status' => ExpenseStatus::Draft];
    }
}
