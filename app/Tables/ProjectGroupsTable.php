<?php

namespace App\Tables;

use App\Models\Project;
use Oriel\Oriel\Schema\Columns\Summarizers\Average;
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Table\Group;

/**
 * The ADR-0098 demos: a groupsOnly() report, and a table whose only selection
 * control is the group checkbox.
 *
 * Shared because two doors need the second one: the page renders it and the
 * archive endpoint re-resolves the posted selection through it (ADR-0022 D2),
 * so the keys a group checkbox wrote are held to the same search and filters
 * the reader saw. Each table carries its own query string identifier, because
 * one page holds both and their group parameters would otherwise collide.
 */
final class ProjectGroupsTable
{
    /**
     * One summary row per group and no record. Turning grouping off in the
     * toolbar gives an ordinary paginated, sortable table back, which is where
     * Oriel parts from v5, whose flag keeps pagination and sort off regardless.
     */
    public static function report(): Table
    {
        return Table::make('project-report')
            ->queryStringIdentifier('report')
            ->query(Project::query())
            ->columns([
                TextColumn::make('name')->label('Project')->searchable()->sortable(),
                TextColumn::make('budget')
                    ->label('Budget')
                    ->money('USD')
                    ->alignEnd()
                    ->sortable()
                    ->summarize([
                        Sum::make()->label('Total')->money('USD'),
                        Average::make()->label('Average')->money('USD'),
                    ]),
                TextColumn::make('tasks_count')
                    ->label('Tasks')
                    ->counts('tasks')
                    ->alignEnd()
                    ->summarize(Sum::make()->label('Total')),
            ])
            ->groups([
                Group::make('status'),
                Group::make('owner.name')->label('Owner'),
            ])
            ->defaultGroup('status')
            ->groupsOnly();
    }

    /**
     * selectGroupsOnly(): no page checkbox and no "Select all" offer, so no one
     * click selects across groups, while the row checkboxes and each group's own
     * checkbox stay. The group checkbox selects its group across every page, so
     * ticking a group that runs past this page archives all of it.
     */
    public static function selection(): Table
    {
        return Table::make('project-groups')
            ->queryStringIdentifier('groups')
            ->query(Project::query())
            ->columns([
                TextColumn::make('name')->label('Project')->searchable(),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->groups([Group::make('status')->collapsible()])
            ->defaultGroup('status')
            ->paginationPageOptions([5, 10, 25])
            ->defaultPaginationPageOption(5)
            ->selectable()
            ->selectGroupsOnly()
            ->toolbarActions([
                Action::make('Archive selected')
                    ->action(route('oriel-group-report.archive', absolute: false))
                    ->accessSelectedRecords()
                    ->requiresConfirmation()
                    ->modalHeading('Archive the selected groups?')
                    ->modalDescription('This will archive the :count selected projects. This is a demo, so no change is saved.')
                    ->modalSubmitActionLabel('Archive')
                    ->modalCancelActionLabel('Keep them'),
            ]);
    }
}
