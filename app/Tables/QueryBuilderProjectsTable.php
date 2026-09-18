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
 * The ADR-0054 demo table, in ONE place because two doors need it.
 *
 * The page renders it, and the bulk endpoint re-resolves the selection through
 * it. That is not tidiness: ADR-0022 D2's whole guarantee is that a select-all
 * in tracking mode is re-resolved from the query string against THE SAME table
 * the reader was looking at. A bulk handler pointed at a different table
 * definition — the projects resource, say, which carries a plain status filter
 * and no query builder at all — would silently ignore the rule tree in the
 * ride-along and act on every row the reader had filtered away. So the factory
 * is the thing that makes "the same table" true rather than intended, and it is
 * the same shape ADR-0022 already used for the shared users table.
 */
final class QueryBuilderProjectsTable
{
    public static function make(): Table
    {
        return Table::make('query-builder')
            ->queryStringIdentifier('qb')
            ->query(Project::query())
            // ADR-0071: zebra striping. This table is the demo for it because
            // it is read-only and dense, which is the shape striping is for,
            // and because its browser test already gates accessibility in both
            // modes over the tinted rows.
            ->striped()
            // ADR-0071: jump-to-first and jump-to-last beside the numbered
            // pager. This table pages, which is what the controls need.
            ->extremePaginationLinks()
            // ADR-0071: per-record classes, in the CONDITIONAL ARRAY form,
            // because that is the shape the fifth election's falsifier turned
            // on and a demo that only showed the string form would leave it
            // undemonstrated. A string key applies its class when its value is
            // truthy, exactly as Laravel's own @class does.
            ->recordClasses(fn (Project $project): array => [
                'font-medium' => $project->is_featured,
                'opacity-70' => $project->status === 'done',
            ])
            ->columns([
                TextColumn::make('name')->sortable()->searchable(),
                TextColumn::make('status')->badge(),
                TextColumn::make('budget')->sortable(),
                // ->size() on an icon column is painted rather than inert as of
                // 2026-09-16: the renderer drew every icon cell at a hard-coded
                // size-4 and read this prop nowhere, so the whole six-case
                // vocabulary was accepted and drawn identically. Large here so
                // the painted box is measurable rather than merely present.
                IconColumn::make('is_featured')->label('Featured')->boolean()->size(IconSize::Large),
            ])
            // ADR-0071: pushColumns() appends rather than replacing. Declared
            // separately here to dogfood the seam Filament exists for, where a
            // service provider's Table::configureUsing() adds a column to every
            // table without a resource's own columns() call clobbering it.
            ->pushColumns([
                TextColumn::make('due_date')->label('Due')->date('M j, Y'),
            ])
            ->filters([
                // Every constraint names an icon (ADR-0054 D1, 2026-08-08).
                // There is no server default, so this is what opting in looks
                // like, and each name is one the ADR-0024 D3 curated registry
                // ships: `circle-check` was already there for the boolean icon
                // column and is reused rather than duplicated under a new name.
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
                        // ADR-0054 slice 2. Deliberately ICON-LESS: every other
                        // constraint above opts into a name from the ADR-0024 D3
                        // curated registry, but the maintainer wants to pick this
                        // one's icon by looking at it rendered rather than by
                        // guessing from a name in isolation, so it ships without
                        // one for that screenshot review.
                        // `waypoints` was registered for this (ADR-0054 slice 2,
                        // D3): built with no icon first and reviewed on the
                        // screenshot, where the only unillustrated row read as a
                        // section heading rather than as a choice.
                        RelationshipConstraint::make('tasks')
                            ->icon('waypoints')
                            ->multiple()
                            ->selectable('title')
                            ->label('Tasks'),
                        NumberConstraint::make('task_estimate')->attribute('tasks.estimate')->integer()->label('Task estimate')->icon('hash'),
                    ])
                    // The 2026-09-18 decision sitting, on v5's own door for a
                    // table. Seven constraints in one column is a menu taller
                    // than most viewports; the width is left to the server's
                    // derivation from the count rather than declared, because
                    // that derivation is the half a hard-coded width would hide.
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
