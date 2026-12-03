<?php

namespace App\Resources\HR\RelationManagers;

use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Schema\Columns\IconColumn;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

/** The demo's employee timesheets manager (`Employees/RelationManagers/TimesheetsRelationManager.php`): read only. */
class EmployeeTimesheetsRelationManager extends RelationManager
{
    protected static string $relationship = 'timesheets';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('project'))
            ->columns([
                TextColumn::make('project.name')->label('Project')->sortable()->weight('medium'),
                TextColumn::make('date')->date()->sortable()->toggleable(),
                TextColumn::make('hours')->numeric(1)->alignEnd()->sortable(),
                IconColumn::make('is_billable')->label('Billable'),
                TextColumn::make('total_cost')->money('USD')->alignEnd()->sortable(),
            ])
            ->defaultSort('date', 'desc');
    }
}
