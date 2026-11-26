<?php

namespace App\Resources\HR\RelationManagers;

use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

/** The demo's employee leave requests manager (`Employees/RelationManagers/LeaveRequestsRelationManager.php`): read only. */
class EmployeeLeaveRequestsRelationManager extends RelationManager
{
    protected static string $relationship = 'leaveRequests';

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('type')->badge()->weight('medium'),
                TextColumn::make('status')->badge(),
                TextColumn::make('start_date')->date()->sortable(),
                TextColumn::make('end_date')->date()->sortable(),
                TextColumn::make('days_requested')->numeric(1)->alignEnd()->sortable(),
            ])
            ->defaultSort('start_date', 'desc');
    }
}
