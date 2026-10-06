<?php

namespace App\Resources\Pages;

use App\Models\Task;
use App\Resources\RelationManagers\WorkItemLabelsRelationManager;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Section;

/** A relation manager on a nested child: the labels sit under the form, in a region of their own. */
class EditProjectWorkItem extends EditRecord
{
    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            ...parent::content(),
            Section::make('Labels')
                ->description('Labels attached to this work item')
                ->schema([
                    Region::make(WorkItemLabelsRelationManager::getQueryStringIdentifier()),
                ]),
        ];
    }

    /**
     * @return array<string, callable(): array<Component>>
     */
    protected function regions(): array
    {
        return [
            WorkItemLabelsRelationManager::getQueryStringIdentifier() => fn (): array => [
                WorkItemLabelsRelationManager::editableTable($this->task()),
            ],
        ];
    }

    private function task(): Task
    {
        /** @var Task $task */
        $task = $this->getRecord();

        return $task;
    }
}
