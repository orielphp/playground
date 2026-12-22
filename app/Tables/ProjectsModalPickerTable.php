<?php

namespace App\Tables;

use App\Models\Project;
use Oriel\Oriel\Schema\Components\Table;

/**
 * The projects picker for a field with no relationship, which names its own query. A `status`
 * argument narrows it, and so does what the field then accepts.
 */
final class ProjectsModalPickerTable
{
    public static function configure(Table $table): Table
    {
        $status = $table->getArguments()['status'] ?? null;

        return ProjectsPickerTable::configure($table->query(Project::query()->with('owner')->when($status, fn ($query) => $query->where('status', $status))));
    }
}
