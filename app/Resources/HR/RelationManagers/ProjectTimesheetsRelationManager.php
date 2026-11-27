<?php

namespace App\Resources\HR\RelationManagers;

use Illuminate\Database\Eloquent\Builder;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Schema\Columns\IconColumn;
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

/** The demo's project timesheets manager (`Projects/RelationManagers/TimesheetsRelationManager.php`): read only, with the hours and cost totals. */
class ProjectTimesheetsRelationManager extends RelationManager
{
    protected static string $relationship = 'timesheets';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('employee'))
            ->columns([
                TextColumn::make('employee.name')->label('Employee')->sortable()->weight('medium'),
                TextColumn::make('date')->date()->sortable(),
                TextColumn::make('hours')->numeric(1)->alignEnd()->sortable()->summarize(Sum::make()->label('Total hours')),
                IconColumn::make('is_billable')->label('Billable'),
                TextColumn::make('total_cost')->money('USD')->alignEnd()->sortable()->summarize(Sum::make()->money('USD')->label('Total cost')),
            ])
            ->defaultSort('date', 'desc');
    }
}
