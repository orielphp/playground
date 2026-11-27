<?php

namespace App\Resources\HR\Pages;

use App\Models\HR\Project;
use App\Resources\HR\ProjectResource;
use App\Resources\HR\RelationManagers\ProjectTasksRelationManager;
use App\Resources\HR\RelationManagers\ProjectTimesheetsRelationManager;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;

/** The demo's ViewProject: the status actions the project's status draws, then Edit, and the two managers as read only tabs below. */
class ViewProject extends ViewRecord
{
    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        /** @var Project $project */
        $project = $this->getRecord();

        return [
            ...array_values(ProjectResource::statusActions("/projects/{$project->id}")),
            ...parent::getHeaderActions(),
        ];
    }

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [...parent::content(), ...EditProject::managerTabs()];
    }

    /**
     * @return array<string, callable(): array<Component>>
     */
    protected function regions(): array
    {
        return [
            ProjectTasksRelationManager::getQueryStringIdentifier() => fn (): array => [ProjectTasksRelationManager::readOnlyTable($this->project())],
            ProjectTimesheetsRelationManager::getQueryStringIdentifier() => fn (): array => [$this->relationTable(ProjectTimesheetsRelationManager::class)],
        ];
    }

    private function project(): Project
    {
        /** @var Project $project */
        $project = $this->getRecord();

        return $project;
    }
}
