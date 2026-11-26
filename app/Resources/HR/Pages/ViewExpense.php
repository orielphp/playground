<?php

namespace App\Resources\HR\Pages;

use App\Resources\HR\ExpenseResource;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Schema\Components\Action;

/** The demo's ViewExpense: the status actions the record's status draws, Flag, then Edit. */
class ViewExpense extends ViewRecord
{
    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        $actions = ExpenseResource::statusActions("/hr/expenses/{$this->getRecord()->getKey()}");

        return [
            ...array_map(fn (string $key): Action => $actions[$key], ['submit', 'approve', 'reject', 'reimburse', 'flag']),
            ...parent::getHeaderActions(),
        ];
    }
}
