<?php

namespace App\Pages;

use App\Tables\QueryBuilderProjectsTable;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Section;

/**
 * The query builder on the Projects table: one constraint per family over columns the table shows,
 * so every family is reachable from one screen and the rows show what the tree compiled to.
 *
 * `AboveContent` rather than the dropdown: a rule tree grows both ways, and a popover holding a
 * nested OR group hides the rows it produces. Always-visible also shows the deferral: the fields
 * hold what was typed and the rows what was applied.
 *
 * The table lives in a shared factory because the bulk endpoint re-resolves a tracking-mode
 * selection through the same definition.
 */
class OrielQueryBuilderPage extends Page
{
    protected static ?string $title = 'Oriel Query Builder';

    protected static ?string $navigationLabel = 'Query builder';

    protected static ?string $navigationIcon = 'list-filter';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 100;

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Section::make('Ask your own question')
                ->description('Pick an attribute, pick a comparison, fill in a value. Rules stack with AND; a rule group joins alternatives with OR. Nothing is applied until you press Apply, and the whole query travels in the URL.')
                ->schema([QueryBuilderProjectsTable::make()]),
        ];
    }
}
