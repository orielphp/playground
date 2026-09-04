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
        // The heading comes off parent::content() so the navigation can sit
        // UNDER the page title rather than above it. Found in the rule 3(b)
        // visual pass: floating above the heading, the pair read as unanchored
        // breadcrumb chrome; under it, the title anchors them and they sit
        // directly above the form they move between. Placement is the author's
        // (ADR-0037 R3), so this is a demo composition choice and not a
        // renderer rule.
        $base = parent::content();
        $heading = array_shift($base);

        return [
            $heading,
            // ADR-0075: previous and next record, inside the SET the reader
            // came from. The table is the same one the list page renders, so the
            // filter, search and sort the row's link carried resolve to the same
            // ordered set here; the neighbours are re-derived from where this
            // record NOW sits rather than from a stored position, so an insert
            // or a delete elsewhere shifts the count and never skips a record.
            RecordNavigation::make()
                ->table(ProjectResource::getTable())
                ->record((string) $this->project()->getKey())
                ->url(fn (string $key): string => ProjectResource::getUrl('edit', ['record' => $key])),
            ...$base,
            Section::make('Tasks')
                ->description('This project\'s work, managed without leaving the page')
                ->schema([
                    // ADR-0039: a PLACEHOLDER, not the table. The table is built
                    // by regions() below, so paging or filtering it reloads only
                    // `regions.tasks` and this content() is never called at all.
                    // Placement is still entirely the author's: a region is an
                    // ordinary node and sits wherever it reads best.
                    Region::make(TasksRelationManager::getQueryStringIdentifier()),
                ]),
            // ADR-0047 demo 1: a BelongsToMany with a pivot `role` column.
            Section::make('Collaborators')
                ->description('Who has access, and in what capacity')
                ->schema([
                    Region::make(CollaboratorsRelationManager::getQueryStringIdentifier()),
                ]),
            // ADR-0047 demo 2: a MorphToMany with a pivot `note` column, shared
            // with Task through the same `labelables` table.
            Section::make('Labels')
                ->description('Labels attached to this project')
                ->schema([
                    Region::make(ProjectLabelsRelationManager::getQueryStringIdentifier()),
                ]),
        ];
    }

    /**
     * The tasks region (ADR-0039 R1b). Declared separately from content() on
     * purpose: this closure is the only thing a region-scoped partial resolves,
     * so the form above, its fill, and its queries are all skipped on every
     * pagination, sort, and filter of the table below.
     *
     * The name comes from the relation manager's own query string identity
     * rather than a literal, which is what makes the region name and the table's
     * state namespace the same string by construction (R2).
     *
     * @return array<string, callable(): array<Component>>
     */
    protected function regions(): array
    {
        return [
            TasksRelationManager::getQueryStringIdentifier() => fn (): array => [
                TasksRelationManager::editableTable($this->project()),
            ],
            CollaboratorsRelationManager::getQueryStringIdentifier() => fn (): array => [
                CollaboratorsRelationManager::editableTable($this->project()),
            ],
            ProjectLabelsRelationManager::getQueryStringIdentifier() => fn (): array => [
                ProjectLabelsRelationManager::editableTable($this->project()),
            ],
        ];
    }

    private function project(): Project
    {
        /** @var Project $project */
        $project = ProjectResource::resolveRecord((string) $this->request()->route('record'));

        return $project;
    }
}
