<?php

namespace App\Tables;

use App\Models\Project;
use Oriel\Oriel\Schema\Columns\IconColumn;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Enums\FiltersLayout;
use Oriel\Oriel\Schema\Enums\IconSize;
use Oriel\Oriel\Schema\Filters\QueryBuilder;
use Oriel\Oriel\Schema\QueryBuilder\BooleanConstraint;
use Oriel\Oriel\Schema\QueryBuilder\DateConstraint;
use Oriel\Oriel\Schema\QueryBuilder\NumberConstraint;
use Oriel\Oriel\Schema\QueryBuilder\RelationshipConstraint;
use Oriel\Oriel\Schema\QueryBuilder\SelectConstraint;
use Oriel\Oriel\Schema\QueryBuilder\TextConstraint;

/**
 * The query builder demo table, in one place because the page renders it and the bulk endpoint
 * re-resolves the selection through it. A tracking-mode select-all is re-resolved from the query
 * string against the same table the reader saw; a handler on a different definition (the projects
 * resource has no query builder) would ignore the rule tree and act on every row the reader
 * filtered away.
 */
final class QueryBuilderProjectsTable
{
    public static function make(): Table
    {
        return Table::make('query-builder')
            ->queryStringIdentifier('qb')
            ->query(Project::query())
            // Zebra striping, on a read-only dense table (the shape striping is for) whose browser
            // test gates accessibility in both modes over the tinted rows.
            ->striped()
            // Jump-to-first and jump-to-last beside the numbered pager, on a table that pages.
            ->extremePaginationLinks()
            // Per-record classes in the conditional array form: a string key applies its class
            // when its value is truthy, as Laravel's @class does.
            ->recordClasses(fn (Project $project): array => [
                'font-medium' => $project->is_featured,
                'opacity-70' => $project->status === 'done',
            ])
            ->columns([
                TextColumn::make('name')->sortable()->searchable(),
                TextColumn::make('status')->badge(),
                TextColumn::make('budget')->sortable(),
                // Large, so the icon column's painted size is measurable rather than merely
                // present.
                IconColumn::make('is_featured')->label('Featured')->boolean()->size(IconSize::Large),
            ])
            // pushColumns() appends rather than replacing, declared separately to dogfood the
            // seam: a service provider's Table::configureUsing() can add a column to every table
            // without a resource's columns() call clobbering it.
            ->pushColumns([
                TextColumn::make('due_date')->label('Due')->date('M j, Y'),
            ])
            ->filters([
                // Every constraint names an icon: there is no server default, so this is what
                // opting in looks like, and each name is in the curated registry.
                QueryBuilder::make()
                    ->constraints([
                        TextConstraint::make('name')->icon('type'),
                        SelectConstraint::make('status')
                            ->icon('chevrons-up-down')
                            ->options([
                                'planned' => 'Planned',
                                'active' => 'Active',
                                'done' => 'Done',
                            ]),
                        NumberConstraint::make('budget')->icon('hash')->integer()->nullable(),
                        BooleanConstraint::make('is_featured')->icon('circle-check')->label('Featured'),
                        DateConstraint::make('due_date')->icon('calendar')->label('Due date')->nullable(),
                        // `waypoints`, chosen on the rendered picker: with no icon, the only
                        // unillustrated row read as a section heading rather than a choice.
                        RelationshipConstraint::make('tasks')
                            ->icon('waypoints')
                            ->multiple()
                            ->selectable('title')
                            ->label('Tasks'),
                        NumberConstraint::make('task_estimate')->attribute('tasks.estimate')->integer()->label('Task estimate')->icon('hash'),
                    ])
                    // Seven constraints in one column is a menu taller than most viewports. The
                    // width is left to the server's derivation from the count, which a hard-coded
                    // width would hide.
                    ->constraintPickerColumns(2),
            ])
            ->filtersLayout(FiltersLayout::AboveContent)
            ->selectable()
            ->toolbarActions([
                Action::make('Archive selected')
                    ->action(route('oriel-query-builder.bulk-archive', absolute: false))
                    ->accessSelectedRecords()
                    ->requiresConfirmation()
                    ->modalHeading('Archive the selected projects?')
                    ->modalDescription('This will archive the :count selected projects. This is a demo, so no change is saved.')
                    ->modalSubmitActionLabel('Archive')
                    ->modalCancelActionLabel('Keep them'),
            ])
            ->paginationPageOptions([5, 10, 25])
            ->defaultPaginationPageOption(10);
    }
}
