<?php

namespace App\Resources\HR\Pages;

use App\Resources\HR\ExpenseResource;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\DeleteAction;

/** The demo's EditExpense: View and Delete in the header. */
class EditExpense extends EditRecord
{
    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        $record = ['record' => $this->getRecord()];

        return [
            Action::make('View')->key('view')->color('gray')->url(ExpenseResource::getUrl('view', $record)),
            DeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return ExpenseResource::savedData($data);
    }
}
