<?php

namespace App\Resources\HR\Pages;

use App\Models\HR\Expense;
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
        /** @var Expense $expense */
        $expense = $this->getRecord();
        $actions = ExpenseResource::statusActions("/hr/expenses/{$expense->id}");

        return [
            ...array_map(fn (string $key): Action => $actions[$key], ['submit', 'approve', 'reject', 'reimburse', 'flag']),
            ...parent::getHeaderActions(),
        ];
    }
}
