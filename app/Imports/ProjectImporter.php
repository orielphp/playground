<?php

declare(strict_types=1);

namespace App\Imports;

use App\Enums\ProjectStatus;
use App\Models\Project;
use Oriel\Oriel\Imports\ImportColumn;
use Oriel\Oriel\Imports\Importer;
use Oriel\Oriel\Imports\Models\Import;

final class ProjectImporter extends Importer
{
    protected static ?string $model = Project::class;

    public static function getColumns(): array
    {
        return [
            ImportColumn::make('name')->requiredMapping()->rules(['required', 'max:255'])->example('Website refresh'),
            // The enum validates the cell and lists its three values in the example file.
            ImportColumn::make('status')->ignoreBlankState()->enum(ProjectStatus::class),
            ImportColumn::make('due_date')->label('Due')->rules(['nullable', 'date'])->example('2026-12-01'),
            ImportColumn::make('budget')->integer()->rules(['nullable', 'integer', 'min:0'])->example('1200'),
            ImportColumn::make('owner')->relationship(resolveUsing: 'email')->guess(['owner email'])->example('ada@example.com'),
        ];
    }

    public function resolveRecord(): Project
    {
        return new Project(['status' => 'planned']);
    }

    public static function getCompletedNotificationBody(Import $import): string
    {
        $body = trans_choice('Your project import finished: 1 row imported.|Your project import finished: :count rows imported.', $import->successful_rows, ['count' => $import->successful_rows]);
        $failed = $import->getFailedRowsCount();

        return $failed === 0 ? $body : $body.' '.trans_choice('1 row failed.|:count rows failed.', $failed, ['count' => $failed]);
    }
}
