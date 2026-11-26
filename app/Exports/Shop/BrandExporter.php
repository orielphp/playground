<?php

declare(strict_types=1);

namespace App\Exports\Shop;

use App\Models\Shop\Brand;
use Oriel\Oriel\Exports\ExportColumn;
use Oriel\Oriel\Exports\Exporter;
use Oriel\Oriel\Exports\Models\Export;

/** The demo's `app/Filament/Exports/Shop/BrandExporter.php`. */
final class BrandExporter extends Exporter
{
    protected static ?string $model = Brand::class;

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('id')->label('ID'),
            ExportColumn::make('name'),
            ExportColumn::make('slug'),
            ExportColumn::make('website'),
            ExportColumn::make('created_at'),
            ExportColumn::make('updated_at')->label('Last modified at'),
        ];
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        $body = 'Your brand export has completed and '.number_format($export->successful_rows).' '.str('row')->plural($export->successful_rows).' exported.';

        if (($failed = $export->getFailedRowsCount()) > 0) {
            $body .= ' '.number_format($failed).' '.str('row')->plural($failed).' failed to export.';
        }

        return $body;
    }
}
