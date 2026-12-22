<?php

namespace App\Tables;

use App\Models\Project;
use Oriel\Oriel\Schema\Components\Table;

/** The projects picker for a field with no relationship, which names its own query. */
final class ProjectsModalPickerTable
{
    public static function configure(Table $table): Table
    {
        return ProjectsPickerTable::configure($table->query(Project::query()->with('owner')));
    }
}
