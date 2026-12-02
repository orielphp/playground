<?php

namespace App\Pages;

use App\Models\Project;
use Illuminate\Database\Eloquent\Collection;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\Layout\Split;
use Oriel\Oriel\Schema\Columns\Layout\Stack;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;

/**
 * The records of a layout table as cards in a grid, one column on a phone, two from md and
 * three from xl. The status stack leaves the card below lg, which carries the same two keys a
 * column does.
 */
class OrielResponsiveCardsPage extends Page
{
    protected static ?string $title = 'Oriel Responsive Cards';

    protected static ?string $navigationLabel = 'Responsive cards';

    protected static ?string $navigationIcon = 'table-properties';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 100;

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Heading::make('Projects as cards')->level(1),

            Text::make('Resize the window. The grid gains a column at md and another at xl.'),

            Table::make('responsive-cards')
                ->query(Project::query())
                ->contentGrid(['md' => 2, 'xl' => 3])
                ->recordUrl(fn (Project $project): string => '/oriel-projects/'.$project->id)
                ->recordTitleAttribute('name')
                ->columns([
                    Split::make([
                        Stack::make([
                            TextColumn::make('name')->label('Project')->weight('bold')->searchable(),
                            TextColumn::make('code')->label('Code'),
                        ])->space(1),
                        Stack::make([
                            TextColumn::make('status')->label('Status')->badge(),
                            TextColumn::make('due_date')->label('Due')->date(),
                        ])->alignEnd()->space(2)->grow(false)->visibleFrom('lg'),
                    ])->from('sm'),
                ])
                ->paginationPageOptions([6, 12])
                ->defaultPaginationPageOption(6)
                // A card's checkbox refuses a third pick and says why, as a headed table's does.
                ->maxSelectableRecords(2)
                ->toolbarActions([
                    BulkAction::make('Star selected')->key('star-selected')
                        ->action(fn (Collection $records) => $records->each->update(['status' => 'starred'])),
                ]),
        ];
    }
}
