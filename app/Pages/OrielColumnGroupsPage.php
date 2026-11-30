<?php

namespace App\Pages;

use App\Models\Project;
use App\Models\SavedView as AppSavedView;
use App\Models\User;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\ColumnGroup;
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Configurations\SavedView;

/**
 * v5's ColumnGroup: headings over runs of columns, in a header row of their own. The project name
 * is ungrouped; Schedule loses its due date below md, Money carries a sortable, summarized member
 * and a raw header bag, and Notes leaves with its own flag below lg. Every member can be toggled
 * from the column manager and reordered inside its group, and each group moves whole by the grip
 * on its heading. A saved view can carry that layout, written by an app-owned route that refuses an
 * order which would split a group.
 */
class OrielColumnGroupsPage extends Page
{
    protected static ?string $title = 'Oriel Column Groups';

    protected static ?string $navigationLabel = 'Column groups';

    protected static ?string $navigationIcon = 'table-properties';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 100;

    public const string VIEWS_TABLE_KEY = 'grouped-projects';

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Heading::make('Column groups')->level(1),

            Text::make('Each heading spans the columns under it that are on the screen. Toggle a column in the manager or narrow the window and the heading narrows with it.'),

            self::projectsTable(),
        ];
    }

    public static function projectsTable(): Table
    {
        return Table::make('grouped-projects')
            ->query(Project::query())
            ->selectable()
            ->reorderableColumns()
            ->columns([
                TextColumn::make('name')->label('Project')->searchable()->sortable()
                    ->extraHeaderAttributes(['data-testid' => 'project-heading', 'data-demo-bag' => 'column-header'])
                    ->extraCellAttributes(['data-testid' => 'project-cell', 'data-demo-bag' => 'column-cell']),
                ColumnGroup::make('Schedule', [
                    TextColumn::make('status')->label('Status')->badge()->toggleable(),
                    TextColumn::make('due_date')->label('Due')->date()->sortable()->toggleable()->visibleFrom('md'),
                ]),
                ColumnGroup::make('Money', [
                    TextColumn::make('budget')->label('Budget')->sortable()->alignEnd()->toggleable()->summarize(Sum::make()->label('Total')),
                    TextColumn::make('code')->label('Code')->toggleable(),
                ])->alignCenter()->extraHeaderAttributes(['data-testid' => 'money-heading']),
                ColumnGroup::make('Notes', [
                    TextColumn::make('description')->label('Description')->limit(24)->toggleable(),
                ])->visibleFrom('lg'),
            ])
            ->paginationPageOptions([5, 10])
            ->defaultPaginationPageOption(5)
            ->savedViews(self::savedViews())
            ->saveViewUsing(route('oriel-column-groups.views', absolute: false))
            ->authorizeSavedViewsUsing(fn (?User $viewer): bool => $viewer !== null);
    }

    /**
     * The reader's own stored views of this table, as Oriel value objects.
     *
     * @return array<SavedView>
     */
    private static function savedViews(): array
    {
        $viewer = request()->user();

        return AppSavedView::query()
            ->visibleTo(self::VIEWS_TABLE_KEY, $viewer instanceof User ? $viewer : null)
            ->get()
            ->map(fn (AppSavedView $view): SavedView => $view->toOriel())
            ->all();
    }
}
