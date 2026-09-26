<?php

namespace App\Tables;

use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\SelectFilter;

/**
 * The projects a task can be moved to, as the table-select demo's picker draws them: v5's table
 * configuration contract, a static configure() the picker hands a Table to.
 */
final class ProjectsPickerTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Name')->searchable()->sortable(),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('owner.name')->label('Owner'),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(['active' => 'Active', 'planned' => 'Planned', 'archived' => 'Archived']),
            ])
            ->defaultSort('name')
            ->defaultPaginationPageOption(5)
            ->paginationPageOptions([5, 10]);
    }
}
