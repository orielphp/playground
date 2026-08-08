<?php

namespace App\Pages;

use App\Tables\QueryBuilderProjectsTable;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Section;

/**
 * ADR-0054: the query builder, on the Projects table.
 *
 * One constraint per slice-1 family, over the five columns the table already
 * shows, so every family is reachable from one screen and the rows are the
 * evidence for what the tree compiled to.
 *
 * The placement is `AboveContent` rather than the default dropdown, and that is
 * a demo decision with a reason: a rule tree grows both ways, and a popover
 * that has to hold a nested OR group at depth three is the one placement where
 * the control cannot be seen while the rows it produces are. Always-visible
 * also makes the ADR-0030 D5 deferral VISIBLE — the fields hold what you typed
 * and the rows hold what you applied — which is the property the deferred-Apply
 * pin asserts.
 *
 * The table itself lives in a shared factory because the bulk endpoint has to
 * re-resolve a tracking-mode selection through the SAME definition; see the
 * note on QueryBuilderProjectsTable.
 */
class OrielQueryBuilderPage extends Page
{
    protected static ?string $title = 'Oriel Query Builder';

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
