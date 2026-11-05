<?php

namespace App\Resources\Pages;

use App\Models\Project;
use App\Resources\ProjectResource;
use App\Resources\RelationManagers\CollaboratorsRelationManager;
use App\Resources\RelationManagers\ProjectLabelsRelationManager;
use App\Resources\RelationManagers\TasksRelationManager;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\RecordNavigation;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Section;

/**
 * Relation manager placement is the author's: its table is an ordinary node, appended to content()
 * inside whatever container reads best, here a Section. Filament auto-appends a Livewire component
 * and lets an author move it only by overriding content() wholesale.
 */
class EditProject extends EditRecord
{
    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        // The header row comes off parent::content() so the navigation sits under the page title,
        // where the title anchors it above the form it moves between; above the heading it read as
        // unanchored breadcrumb chrome.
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
                ->url(fn (string $key): string => ProjectResource::getUrl('edit', ['record' => $key])),
            ...$base,
            Section::make('Tasks')
                ->description('This project\'s work, managed without leaving the page')
                ->schema([
                    // A placeholder, not the table: regions() builds it, so paging or filtering
                    // reloads only `regions.tasks` and content() is not called.
                    Region::make(TasksRelationManager::getQueryStringIdentifier()),
                ]),
            // A BelongsToMany with a pivot `role` column.
            Section::make('Collaborators')
                ->description('Who has access, and in what capacity')
                ->schema([
                    Region::make(CollaboratorsRelationManager::getQueryStringIdentifier()),
                ]),
            // A MorphToMany with a pivot `note` column, sharing the `labelables` table with Task.
            Section::make('Labels')
                ->description('Labels attached to this project')
                ->schema([
                    Region::make(ProjectLabelsRelationManager::getQueryStringIdentifier()),
                ]),
        ];
    }

    /**
     * The tasks region, declared apart from content() because this closure is all a region-scoped
     * partial resolves: the form above, its fill and its queries are skipped on every page, sort
     * and filter of the table.
     *
     * The name is the relation manager's own query string identity, so the region name and the
     * table's state namespace are the same string by construction.
     *
     * @return array<string, callable(): array<Component>>
     */
    protected function regions(): array
    {
        return [
            TasksRelationManager::getQueryStringIdentifier() => fn (): array => [
                TasksRelationManager::getDeclaredTable($this->project()),
            ],
            CollaboratorsRelationManager::getQueryStringIdentifier() => fn (): array => [
                CollaboratorsRelationManager::getDeclaredTable($this->project()),
            ],
            ProjectLabelsRelationManager::getQueryStringIdentifier() => fn (): array => [
                ProjectLabelsRelationManager::getDeclaredTable($this->project()),
            ],
        ];
    }

    private function project(): Project
    {
        /** @var Project $project */
        $project = $this->getRecord();

        return $project;
    }
}
