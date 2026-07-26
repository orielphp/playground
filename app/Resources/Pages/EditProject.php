<?php

namespace App\Resources\Pages;

use App\Models\Project;
use App\Resources\ProjectResource;
use App\Resources\RelationManagers\TasksRelationManager;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Section;

/**
 * The ADR-0037 R3 demo: placement is the AUTHOR'S. The relation manager's table
 * is an ordinary node, so putting it below the form means appending it to
 * content() inside whatever container reads best — here a Section, which needed
 * no new placement concept at all. Filament reaches the same layout by
 * auto-appending a Livewire component and only lets an author move it by
 * overriding content() wholesale.
 */
class EditProject extends EditRecord
{
    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            ...parent::content(),
            Section::make('Tasks')
                ->description('This project\'s work, managed without leaving the page')
                ->schema([
                    TasksRelationManager::editableTable($this->project()),
                ]),
        ];
    }

    private function project(): Project
    {
        /** @var Project $project */
        $project = ProjectResource::resolveRecord((string) $this->request()->route('record'));

        return $project;
    }
}
