<?php

namespace App\Pages;

use App\Models\Project;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\ColumnGroup;
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;

/**
 * v5's ColumnGroup: headings over runs of columns, in a header row of their own. The project name
 * is ungrouped; Schedule loses its due date below md, Money carries a sortable, summarized member
 * and a raw header bag, and Notes leaves with its own flag below lg. Every member can be toggled
 * from the column manager and reordered inside its group.
 */
class OrielColumnGroupsPage extends Page
{
    protected static ?string $title = 'Oriel Column Groups';

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Heading::make('Column groups')->level(1),

            Text::make('Each heading spans the columns under it that are on the screen. Toggle a column in the manager or narrow the window and the heading narrows with it.'),

            Table::make('grouped-projects')
                ->query(Project::query())
                ->selectable()
                ->reorderableColumns()
                ->columns([
                    TextColumn::make('name')->label('Project')->searchable()->sortable(),
                    ColumnGroup::make('Schedule', [
                        TextColumn::make('status')->label('Status')->badge()->toggleable(),
                        TextColumn::make('due_date')->label('Due')->date()->sortable()->toggleable()->visibleFrom('md'),
                    ]),
                    ColumnGroup::make('Money', [
                        TextColumn::make('budget')->label('Budget')->sortable()->alignEnd()->toggleable()->summarize(Sum::make()->label('Total')),
                        TextColumn::make('code')->label('Code')->toggleable(),
                    ])->alignCenter()->extraHeaderAttributes(['data-testid' => 'money-heading']),
                    ColumnGroup::make('Notes', [
                        TextColumn::make('description')->label('Description')->limit(24)->toggleable(),
                    ])->visibleFrom('lg'),
                ])
                ->paginationPageOptions([5, 10])
                ->defaultPaginationPageOption(5),
        ];
    }
}
