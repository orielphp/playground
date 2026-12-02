<?php

namespace App\Pages;

use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\SelectColumn;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Columns\TextInputColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;

/**
 * The SelectColumn tail on one table: a disabled option the whitelist also refuses, a remembered
 * list, the native control, the relationship source served lazily and capped, the dropdown's side,
 * an opted-out wrap and the column's own words for each list state. Every cell posts to one
 * app-owned route that validates against table(), the declaration that rendered the page.
 */
class OrielSelectCellsPage extends Page
{
    protected static ?string $title = 'Oriel Select Cells';

    protected static ?string $navigationLabel = 'Select cells';

    protected static ?string $navigationIcon = 'table-properties';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 100;

    public const string CELL_URL = '/oriel-select-cells/{key}/cell';

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Heading::make('Select cells')->level(1),

            Text::make('Every select here commits on change. A project with no budget cannot be marked done, the owner list holds only verified people, and the server refuses whatever the cell would not offer.'),

            self::table(),
        ];
    }

    public static function table(): Table
    {
        return Table::make('select-cells')
            ->query(Project::query()->with(['owner', 'reviewer']))
            ->columns([
                TextColumn::make('name')->label('Project'),
                // A Closure condition may read the row, so the list rides each cell; the same
                // condition removes Done from what this row may write.
                SelectColumn::make('status')
                    ->label('Status')
                    ->options(fn (): array => ['planned' => 'Planned', 'active' => 'Active', 'done' => 'Done'])
                    ->rememberOptions()
                    ->disableOptionWhen(fn (string $value, Project $record): bool => $value === 'done' && $record->budget === null)
                    ->selectablePlaceholder(false)
                    ->extraInputAttributes(['data-testid' => 'status-control', 'data-demo-bag' => 'input'])
                    ->updateStateUsing(self::CELL_URL, 'patch'),
                SelectColumn::make('colour')
                    ->label('Colour')
                    ->options(['#2563eb' => 'Blue', '#f59e0b' => 'Amber', '#16a34a' => 'Green', '#dc2626' => 'Red'])
                    ->native()
                    ->placeholder('None')
                    ->extraInputAttributes(['data-testid' => 'colour-control', 'data-demo-bag' => 'input'])
                    ->updateStateUsing(self::CELL_URL, 'patch'),
                // Lazy: the url carries no {key}, because the related set is the same for every row.
                SelectColumn::make('owner_id')
                    ->label('Owner')
                    ->optionsRelationship('owner', 'name', fn (Builder $query): Builder => $query->whereNotNull('email_verified_at'))
                    ->searchableOptions()
                    ->optionsUrl('/oriel-select-cells/owner-options')
                    ->optionsSearchDebounce(200)
                    ->optionsLimit(3)
                    ->position('top')
                    ->placeholder('Unowned')
                    ->optionsLoadingMessage('Fetching people…')
                    ->optionsSearchingMessage('Looking for people…')
                    ->noOptionsMessage('Nobody can own a project yet')
                    ->noOptionsSearchResultsMessage('Nobody by that name')
                    ->extraInputAttributes(['data-testid' => 'owner-control', 'data-demo-bag' => 'input'])
                    ->updateStateUsing(self::CELL_URL, 'patch'),
                SelectColumn::make('reviewer_id')
                    ->label('Reviewer')
                    // The demo people only, since the label shows the address (decision D1).
                    ->optionsRelationship('reviewer', modifyQueryUsing: fn (Builder $query): Builder => $query->where('demo', true))
                    ->getOptionLabelFromRecordUsing(fn (User $record): string => "{$record->name} <{$record->email}>")
                    ->wrapOptionLabels(false)
                    ->placeholder('Unreviewed')
                    ->updateStateUsing(self::CELL_URL, 'patch'),
                // Hidden by its author: never drawn, and refused by the edit route like an
                // undeclared column.
                TextInputColumn::make('code')
                    ->label('Code')
                    ->hidden()
                    ->updateStateUsing(self::CELL_URL, 'patch'),
            ])
            ->paginationPageOptions([10])
            ->defaultPaginationPageOption(10);
    }
}
