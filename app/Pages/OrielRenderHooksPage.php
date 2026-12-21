<?php

namespace App\Pages;

use App\Models\Shop\Brand;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Table\Group;
use Oriel\Oriel\Schema\Filters\SelectFilter;

/**
 * The table control hooks: one table with every control v5 draws, and a render hook beside each of
 * them (registered in AppServiceProvider, scoped to this page). A hook is a place to put a node,
 * so each one here is a small badge that names the point it fills. The shell's own points (body,
 * layout, content, footer) carry a badge too when the page is asked with `?hooks`, and the footer
 * an action that leaves a note.
 */
class OrielRenderHooksPage extends Page
{
    protected static ?string $title = 'Oriel Render Hooks';

    protected static ?string $navigationLabel = 'Render hooks';

    protected static ?string $navigationIcon = 'anchor';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 105;

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Section::make('Table control hooks')
                ->description('Each badge is a render hook registered beside the control it names.')
                ->schema([$this->table()]),
        ];
    }

    private function table(): Table
    {
        return Table::make('hooked-brands')
            ->queryStringIdentifier('brands')
            ->query(Brand::query()->orderBy('sort'))
            ->heading('Brands')
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('website')->toggleable(),
            ])
            ->filters([SelectFilter::make('is_visible')->label('Visibility')->options(['1' => 'Visible', '0' => 'Hidden'])])
            ->reorderable('sort')
            ->reorderUsing(route('shop.brands.reorder', absolute: false))
            ->groups([Group::make('is_visible')->label('Visibility')])
            ->toolbarActions([BulkAction::make('Archive')->key('archive')->action(fn () => null)])
            ->paginationPageOptions([5, 10])
            ->defaultPaginationPageOption(5);
    }
}
