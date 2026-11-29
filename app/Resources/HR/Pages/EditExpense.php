<?php

namespace App\Resources\HR\Pages;

use App\Resources\HR\ExpenseResource;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Schema\Components\Action;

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
            ExpenseResource::deleteAction()->action(ExpenseResource::routeUrl('destroy', $record)),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return ExpenseResource::savedData($data);
    }
}
