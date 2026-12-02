<?php

declare(strict_types=1);

namespace App\Exports;

use App\Models\User;
use Oriel\Oriel\Exports\ExportColumn;
use Oriel\Oriel\Exports\Exporter;
use Oriel\Oriel\Exports\Models\Export;

final class UserExporter extends Exporter
{
    protected static ?string $model = User::class;

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('name'),
            ExportColumn::make('email'),
            ExportColumn::make('role'),
        ];
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        return trans_choice('Your user export is ready: 1 row.|Your user export is ready: :count rows.', $export->successful_rows, ['count' => $export->successful_rows]);
    }
}
