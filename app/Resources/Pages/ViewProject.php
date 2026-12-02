<?php

namespace App\Resources\Pages;

use App\Models\Project;
use App\Resources\ProjectWorkItemResource;
use App\Resources\RelationManagers\CollaboratorsRelationManager;
use App\Resources\RelationManagers\ProjectLabelsRelationManager;
use App\Resources\RelationManagers\TasksRelationManager;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Stat;

/**
 * The same relation managers, drawn read only as v5 draws them on a ViewRecord page: table() leaves
 * out its writes and the write factories hide. The tasks table keeps its query string identity, so
 * it still paginates and sorts under `tasks[...]`.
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
                    $this->relationTable(TasksRelationManager::class),
                ]),
            Section::make('Collaborators')
                ->description('Read-only here; manage them alongside the form')
                ->schema([
                    $this->relationTable(CollaboratorsRelationManager::class),
                ]),
            Section::make('Labels')
                ->description('Read-only here; manage them alongside the form')
                ->schema([
                    $this->relationTable(ProjectLabelsRelationManager::class),
                ]),
        ];
    }

    /**
     * Header widgets with the record in scope, v5's resource-page widget case. They land between
     * the header and the infolist, because the band is part of what parent::content() returns.
     *
     * @return array<Component>
     */
    protected function getHeaderWidgets(): array
    {
        $project = $this->project();

        return [
            Stat::make('Tasks', fn (): int => $project->tasks()->count()),
            Stat::make('Open tasks', fn (): int => $project->tasks()->where('done', false)->count()),
            Stat::make('Collaborators', fn (): int => $project->collaborators()->count()),
        ];
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            ...parent::getHeaderActions(),
            Action::make('Work items')
                ->url(ProjectWorkItemResource::getUrl('index', ['project' => $this->project()])),
        ];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 3;
    }

    private function project(): Project
    {
        /** @var Project $project */
        $project = $this->getRecord();

        return $project;
    }
}
