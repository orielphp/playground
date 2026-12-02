<?php

namespace App\Resources\HR\Pages;

use App\Resources\HR\ExpenseResource;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\ViewAction;

/** The demo's EditExpense: View and Delete in the header. */
class EditExpense extends EditRecord
{
    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return ExpenseResource::savedData($data);
    }
}
