<?php

namespace App\Pages;

use App\Models\Project;
use App\Models\Task;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Enums\PaginationMode;

/**
 * The two pagination modes that skip the count, one table each on one page, so each needs its own
 * query string identity. That puts the cursor on a namespaced page key, where Laravel's own
 * resolver would read the wrong one.
 */
class OrielPaginationModesPage extends Page
{
    protected static ?string $title = 'Oriel Pagination';

    protected static ?string $navigationLabel = 'Pagination';

    protected static ?string $navigationIcon = 'list-ordered';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 100;

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Heading::make('Pagination without a count')->level(1),

            Text::make('Neither table counts its rows. The first pages by number and reads one row past the page to know there is more; the second pages by the last row\'s own values, which stays fast however deep you go.'),

            Section::make('Recent tasks')
                ->description('Simple mode: Previous and Next by page number.')
                ->schema([
                    Table::make('activity')
                        ->queryStringIdentifier('activity')
                        ->query(Task::query()->latest('id'))
                        ->columns([
                            TextColumn::make('title')->label('Task'),
                            TextColumn::make('done')->label('Done')->formatStateUsing(fn (mixed $state): string => $state ? 'Yes' : 'No'),
                        ])
                        ->paginationPageOptions([5, 10])
                        ->defaultPaginationPageOption(5)
                        ->paginationMode(PaginationMode::Simple),
                ]),

            Section::make('Project ledger')
                ->description('Cursor mode: the page key carries a token, and a sort starts it over.')
                ->schema([
                    Table::make('ledger')
                        ->queryStringIdentifier('ledger')
                        ->query(Project::query())
                        ->columns([
                            TextColumn::make('name')->label('Project')->sortable(),
                            TextColumn::make('status')->label('Status')->badge(),
                            TextColumn::make('budget')->label('Budget')->money('USD')->sortable(),
                        ])
                        ->paginationPageOptions([5, 10])
                        ->defaultPaginationPageOption(5)
                        ->paginationMode(PaginationMode::Cursor),
                ]),
        ];
    }
}
