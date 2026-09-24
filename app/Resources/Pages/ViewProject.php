<?php

namespace App\Resources\Pages;

use App\Models\Project;
use App\Resources\ProjectResource;
use App\Resources\RelationManagers\CollaboratorsRelationManager;
use App\Resources\RelationManagers\ProjectLabelsRelationManager;
use App\Resources\RelationManagers\TasksRelationManager;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\RecordNavigation;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Stat;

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
        // The header row (the heading with its Edit action beside it, ADR-0100
        // D1) comes off parent::content() so the navigation can sit UNDER the
        // page title rather than above it. Found in the rule 3(b)
        // visual pass: floating above the heading, the pair read as unanchored
        // breadcrumb chrome; under it, the title anchors them and they sit
        // directly above the form they move between. Placement is the author's
        // (ADR-0037 R3), so this is a demo composition choice and not a
        // renderer rule.
        $base = parent::content();
        $header = array_shift($base);

        return [
            $header,
            // ADR-0075: previous and next record, inside the SET the reader
            // came from. The table is the same one the list page renders, so the
            // filter, search and sort the row's link carried resolve to the same
            // ordered set here; the neighbours are re-derived from where this
            // record NOW sits rather than from a stored position, so an insert
            // or a delete elsewhere shifts the count and never skips a record.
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
     * ADR-0100 D1: header widgets with the record in scope, v5's resource-page
     * widget case. They land between the navigation and the infolist, because
     * the band is part of what parent::content() returns after the header.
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
