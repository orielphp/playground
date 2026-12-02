<?php

namespace App\Tables;

use Illuminate\Database\Eloquent\Builder;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

/** The people a project's collaborators are picked from in the table-select demo. */
final class UsersPickerTable
{
    public static function configure(Table $table): Table
    {
        return $table
            // The demo people only, since the table lists their addresses (decision D1).
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('demo', true))
            ->columns([
                TextColumn::make('name')->label('Name')->searchable()->sortable(),
                TextColumn::make('email')->label('Email')->searchable(),
            ])
            ->defaultSort('name')
            ->defaultPaginationPageOption(5)
            ->paginationPageOptions([5, 10]);
    }
}
