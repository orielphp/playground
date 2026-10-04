<?php

namespace App\Resources\Pages;

use App\Models\Project;
use App\Resources\ProjectResource;
use App\Resources\ProjectWorkItemResource;
use App\Resources\RelationManagers\CollaboratorsRelationManager;
use App\Resources\RelationManagers\ProjectLabelsRelationManager;
use App\Resources\RelationManagers\TasksRelationManager;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\RecordNavigation;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Stat;

/**
 * The same relation manager, read-only: the same table with no actions declared. v5 denies every
 * mutating action's authorization on a ViewRecord page; here nothing was declared to deny. The
 * table keeps its query string identity, so it still paginates and sorts under `tasks[...]`.
 */
class ViewProject extends ViewRecord
{
    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        // The header row (the heading with its Edit action) comes off parent::content() so the
        // navigation sits under the page title, where the title anchors it; above the heading it
        // read as unanchored breadcrumb chrome.
        $base = parent::content();
        $header = array_shift($base);

        return [
            $header,
            // Previous and next record inside the set the reader came from: the table is the list
            // page's, so the filter, search and sort the row's link carried resolve to the same
            // ordered set. Neighbours are re-derived from where the record sits now, so an insert
            // or delete elsewhere never skips a record.
            RecordNavigation::make()
                ->table(ProjectResource::getTable())
                ->record((string) $this->project()->getKey())
                ->url(fn (string $key): string => ProjectResource::getUrl('view', ['record' => $key])),
            ...$base,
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

    /**
     * Header widgets with the record in scope, v5's resource-page widget case. They land between
     * the navigation and the infolist, because the band is part of what parent::content() returns
     * after the header.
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
