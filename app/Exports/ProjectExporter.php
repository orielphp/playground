<?php

declare(strict_types=1);

namespace App\Exports;

use App\Models\Project;
use Oriel\Oriel\Exports\ExportColumn;
use Oriel\Oriel\Exports\Exporter;
use Oriel\Oriel\Exports\Models\Export;

final class ProjectExporter extends Exporter
{
    protected static ?string $model = Project::class;

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('name'),
            ExportColumn::make('status')->formatStateUsing(fn (string $state): string => ucfirst($state)),
            ExportColumn::make('owner.name')->label('Owner'),
            ExportColumn::make('tasks_count')->counts('tasks')->label('Tasks'),
            ExportColumn::make('due_date')->label('Due')->enabledByDefault(false),
            ExportColumn::make('description')->words(12)->preventFormulaInjection()->enabledByDefault(false),
        ];
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        return trans_choice('Your project export is ready: 1 row.|Your project export is ready: :count rows.', $export->successful_rows, ['count' => $export->successful_rows]);
    }
}
