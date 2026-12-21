<?php

namespace App\Pages;

use App\Models\Project;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\SelectFilter;

/**
 * A table that remembers the reader's sort, search and filters in the session. Not in the
 * navigation.
 */
class OrielSessionStatePage extends Page
{
    protected static ?string $title = 'Oriel Session State';

    protected static bool $shouldRegisterNavigation = false;

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Table::make('remembered-projects')
                ->query(Project::query())
                ->columns([
                    TextColumn::make('name')->label('Project')->searchable()->sortable(),
                    TextColumn::make('status')->label('Status')->badge(),
                ])
                ->filters([SelectFilter::make('status')->options(['active' => 'Active', 'done' => 'Done'])])
                ->persistInSession(),
        ];
    }
}
