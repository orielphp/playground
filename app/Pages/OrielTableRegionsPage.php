<?php

namespace App\Pages;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Badge;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Configurations\SavedView;
use Oriel\Oriel\Schema\Enums\TableRegion;
use Oriel\Oriel\Schema\Filters\Filter;
use Oriel\Oriel\Schema\Filters\SelectFilter;

/**
 * A table's own chrome placed the way the trial consumer places it: host actions at the end of
 * the search row, a filter at its start, saved views as a shortcut bar, notes above and below
 * the records and a footer, attribute bags on the table, toolbar and pagination, and a column
 * layout the server keeps in the reader's session.
 */
class OrielTableRegionsPage extends Page
{
    protected static ?string $title = 'Oriel Table Regions';

    protected static ?string $navigationLabel = 'Table regions';

    protected static ?string $navigationIcon = 'table-properties';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 100;

    public const string COLUMNS_SESSION_KEY = 'oriel-table-regions.columns';

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Heading::make('Crew')->level(1),
            self::table(),
        ];
    }

    public static function table(): Table
    {
        return Table::make('crew')
            // The demo people only, so no address of an account that can sign in is listed (decision D1).
            ->query(User::query()->where('demo', true))
            ->columns([
                TextColumn::make('name')->sortable()->searchable(),
                TextColumn::make('role')->badge(),
                TextColumn::make('email')->toggleable(),
                TextColumn::make('created_at')->label('Registered')->date('M j, Y')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->reorderableColumns()
            ->defaultSort('name')
            ->filters([
                SelectFilter::make('role')->options(['admin' => 'Admin', 'member' => 'Member'])->placement(TableRegion::ToolbarStart),
                Filter::make('subscribed')->label('Subscribed only')->query(fn (Builder $query): Builder => $query->where('subscribed', true)),
            ])
            ->toolbarStart([Badge::make('Season 2026')->color('info')])
            ->toolbarEnd([
                ActionGroup::make([
                    Action::make('CSV')->url('/oriel-table-regions?export=csv'),
                    Action::make('Spreadsheet')->url('/oriel-table-regions?export=xlsx'),
                ])->label('Export'),
                Action::make('Broadcast')->icon('mail')->url('/oriel-notifications'),
            ])
            ->savedViews([
                SavedView::make('admins', 'Admins')->parameters(['filter' => ['role' => ['value' => 'admin']]])->shortcut(),
                SavedView::make('members', 'Members')->parameters(['filter' => ['role' => ['value' => 'member']]])->shortcut(),
                SavedView::make('newest', 'Newest first')->parameters(['sort' => '-created_at']),
            ])
            ->aboveContent([Text::make('Everyone with access to the current season.')->color('gray')])
            ->belowContent([Text::make('Archived crew are not listed.')->color('gray')])
            ->footer([Text::make('Synced nightly from the directory.')->color('gray')])
            ->extraAttributes(['data-testid' => 'crew-table'])
            ->extraToolbarAttributes(['data-testid' => 'crew-toolbar'])
            ->extraPaginationAttributes(['data-testid' => 'crew-pagination'])
            ->persistColumnsUsing(
                fn (Request $request): ?array => is_array($columns = $request->session()->get(self::COLUMNS_SESSION_KEY)) ? $columns : null,
                fn (array $columns, Request $request) => $request->session()->put(self::COLUMNS_SESSION_KEY, $columns),
            )
            ->paginationPageOptions([5, 10])
            ->defaultPaginationPageOption(5);
    }
}
