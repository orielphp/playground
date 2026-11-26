<?php

declare(strict_types=1);

namespace App\Imports\Shop;

use App\Models\Shop\ProductCategory;
use Oriel\Oriel\Imports\ImportColumn;
use Oriel\Oriel\Imports\Importer;
use Oriel\Oriel\Imports\Models\Import;

/** The demo's `app/Filament/Imports/Shop/CategoryImporter.php`. */
final class CategoryImporter extends Importer
{
    protected static ?string $model = ProductCategory::class;

    public static function getColumns(): array
    {
        return [
            ImportColumn::make('name')->requiredMapping()->rules(['required', 'max:255'])->example('Category A'),
            ImportColumn::make('slug')->requiredMapping()->rules(['required', 'max:255'])->example('category-a'),
            ImportColumn::make('parent')->relationship(resolveUsing: ['name', 'slug'])->example('Category B'),
            ImportColumn::make('description')->example('This is the description for Category A.'),
            ImportColumn::make('position')->requiredMapping()->numeric()->rules(['required', 'integer'])->example('1'),
            ImportColumn::make('is_visible')->label('Visibility')->requiredMapping()->boolean()->rules(['required', 'boolean'])->example('yes'),
            ImportColumn::make('seo_title')->label('SEO title')->rules(['max:60'])->example('Awesome Category A'),
            ImportColumn::make('seo_description')->label('SEO description')->rules(['max:160'])->example('Wow! It\'s just so amazing.'),
        ];
    }

    public function resolveRecord(): ProductCategory
    {
        return ProductCategory::query()->firstOrNew(['slug' => $this->data['slug']]);
    }

    public static function getCompletedNotificationBody(Import $import): string
    {
        $body = 'Your shop category import has completed and '.number_format($import->successful_rows).' '.str('row')->plural($import->successful_rows).' imported.';

        if (($failed = $import->getFailedRowsCount()) > 0) {
            $body .= ' '.number_format($failed).' '.str('row')->plural($failed).' failed to import.';
        }

        return $body;
    }
}
