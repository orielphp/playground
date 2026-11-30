<?php

namespace App\Pages;

use App\Tables\ProjectGroupsTable;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Section;

/**
 * Grouping as a report and as a selection: the first table shows each group's totals and no
 * record; the second selects whole groups, across pages.
 */
class OrielGroupReportPage extends Page
{
    protected static ?string $title = 'Oriel Group Report';

    protected static ?string $navigationLabel = 'Groups';

    protected static ?string $navigationIcon = 'group';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 100;

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Section::make('Budget by group')
                ->description('One row per group, totalled over every project in it. Pick another group, or turn grouping off to see the projects themselves.')
                ->schema([ProjectGroupsTable::report()]),
            Section::make('Archive whole groups')
                ->description('Each group\'s checkbox selects every project in it, on this page and the next. There is no select-all here, so no single click selects across groups.')
                ->schema([ProjectGroupsTable::selection()]),
        ];
    }
}
