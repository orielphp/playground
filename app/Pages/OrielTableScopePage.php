<?php

namespace App\Pages;

use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;

/**
 * A scope on the table's own query. Every read the table makes sits inside it, the search
 * included, so a project the scope leaves out cannot be reached by typing its name.
 */
class OrielTableScopePage extends Page
{
    protected static ?string $title = 'Oriel Table Scope';

    protected static ?string $navigationLabel = 'Table scope';

    protected static ?string $navigationIcon = 'table-properties';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 100;

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Heading::make('A table with a query scope')->level(1),

            Text::make('Only active projects are here. The scope holds for the count, the search and the sort alike: searching for a project that is done finds nothing.'),

            Table::make('active-projects')
                ->query(Project::query())
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'active'))
                ->columns([
                    TextColumn::make('name')->label('Project')->searchable()->sortable(),
                    TextColumn::make('status')->label('Status')->badge(),
                ])
                ->paginationPageOptions([5, 10])
                ->defaultPaginationPageOption(5),
        ];
    }
}
