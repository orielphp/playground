<?php

namespace App\Pages;

use App\Models\Project;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;

/**
 * A table that answers a phone and a desktop. The code is there for the phone alone and leaves
 * at md, where the project name becomes the row's link; the status, due date and budget arrive
 * at sm, md and lg; the description arrives at xl and the column manager lists it too. Below sm
 * every row stacks into labelled pairs.
 */
class OrielResponsivePage extends Page
{
    protected static ?string $title = 'Oriel Responsive Table';

    protected static ?string $navigationLabel = 'Responsive table';

    protected static ?string $navigationIcon = 'table-properties';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 100;

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Heading::make('A responsive table')->level(1),

            Text::make('Resize the window. A column leaves or arrives at its breakpoint, the row link moves with it, and below sm each row stacks.'),

            Table::make('responsive-projects')
                ->query(Project::query())
                ->stackedOnMobile()
                ->selectable()
                ->recordUrl(fn (Project $project): string => '/oriel-projects/'.$project->id)
                ->recordTitleAttribute('name')
                ->columns([
                    TextColumn::make('code')->label('Code')->hiddenFrom('md'),
                    TextColumn::make('name')->label('Project')->searchable()->sortable(),
                    TextColumn::make('status')->label('Status')->badge()->visibleFrom('sm'),
                    TextColumn::make('due_date')->label('Due')->date()->sortable()->visibleFrom('md'),
                    TextColumn::make('budget')->label('Budget')->sortable()->visibleFrom('lg')->summarize(Sum::make()->label('Total')),
                    TextColumn::make('description')->label('Description')->limit(32)->toggleable()->visibleFrom('xl'),
                ])
                ->paginationPageOptions([5, 10])
                ->defaultPaginationPageOption(5),
        ];
    }
}
