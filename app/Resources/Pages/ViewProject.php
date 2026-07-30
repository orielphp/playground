<?php

namespace App\Resources\Pages;

use App\Models\Project;
use App\Resources\ProjectResource;
use App\Resources\RelationManagers\CollaboratorsRelationManager;
use App\Resources\RelationManagers\ProjectLabelsRelationManager;
use App\Resources\RelationManagers\TasksRelationManager;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Section;

/**
 * The ADR-0037 R4 demo: the same relation manager, read-only. It is the same
 * table with no actions declared, which is the whole implementation. v5 gets
 * there by denying every mutating action's authorization on a ViewRecord page;
 * here there is nothing to deny, because nothing was declared.
 *
 * The table still carries its query string identity, so it still paginates and
 * sorts under `tasks[...]`: reading is exactly what read-only leaves alone.
 */
class ViewProject extends ViewRecord
{
    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            ...parent::content(),
            Section::make('Tasks')
                ->description('Read-only here; manage them alongside the form')
                ->schema([
                    TasksRelationManager::readOnlyTable($this->project()),
                ]),
            Section::make('Collaborators')
                ->description('Read-only here; manage them alongside the form')
                ->schema([
                    CollaboratorsRelationManager::readOnlyTable($this->project()),
                ]),
            Section::make('Labels')
                ->description('Read-only here; manage them alongside the form')
                ->schema([
                    ProjectLabelsRelationManager::readOnlyTable($this->project()),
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
