<?php

namespace App\Pages;

use App\Models\Project;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Configurations\SavedView;
use Oriel\Oriel\Schema\Support\DeferredRegion;

/**
 * Three machineries inside deferred regions, each with a reason to care when its nodes appear:
 *
 * - A table with saved views. A view is expanded server side in `tableState()`, so the region's
 * own request must still carry the first paint's `?view=`. It does, because a partial reload
 * visits the same URL.
 * - A reactive form. Its first-render seed is built when it serializes, which for a deferred
 * region is the second request; nothing about the seed depends on which request that is.
 * - A non-navigating save, reused verbatim from its own demo: it posts its own body to its own
 * endpoint and consults no region.
 *
 * All three regions load on page load. The visible trigger has its demo on the dashboard, and
 * using it here would make every assertion scroll first.
 */
class OrielDeferredPage extends Page
{
    protected static ?string $title = 'Oriel Deferred Regions';

    protected static ?string $navigationLabel = 'Deferred';

    protected static ?string $navigationIcon = 'timer';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 400;

    /** The region name is the table's query-string identity, used in three places and spelled once. */
    private const string ROSTER_REGION = 'roster';

    private const string REACTIVE_REGION = 'reactive';

    private const string SAVE_REGION = 'save';

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Heading::make('Deferred regions')->level(1),

            Text::make('Nothing below this line is resolved when the page first paints. Each section asks for its own content on its own request, and paints a skeleton until it arrives.'),

            Section::make('A table with saved views')
                ->description('Apply a view, then reload: the ?view= is expanded on the region\'s own request, not the page\'s.')
                // 26rem is measured: the arrived table block is 420px, and a hint that
                // under-reserves makes the page jump on arrival just as one reserving nothing
                // does.
                ->schema([Region::make(self::ROSTER_REGION)->skeleton(height: '26rem', lines: 5)]),

            Section::make('A reactive form')
                ->description('Its conditions are evaluated on the server. The first render happens on the region\'s request rather than the page\'s, and the seed does not care.')
                ->schema([Region::make(self::REACTIVE_REGION)->skeleton(lines: 3)]),

            Section::make('A form that saves without navigating')
                ->description('The ADR-0068 demo, unchanged, inside a deferred region.')
                ->schema([Region::make(self::SAVE_REGION)->skeleton(lines: 4)]),
        ];
    }

    /**
     * @return array<string, (callable(): array<Component>)|DeferredRegion>
     */
    protected function regions(): array
    {
        return [
            self::ROSTER_REGION => DeferredRegion::make(fn (): array => [
                Table::make('roster-table')
                    ->queryStringIdentifier(self::ROSTER_REGION)
                    ->query(Project::query())
                    ->columns([
                        TextColumn::make('name')->label('Project')->sortable()->searchable(),
                        TextColumn::make('status')->label('Status')->sortable()->badge(),
                        TextColumn::make('budget')->label('Budget')->sortable(),
                    ])
                    ->savedViews(self::views())
                    ->paginationPageOptions([5, 10]),
            ]),

            self::REACTIVE_REGION => DeferredRegion::make(fn (): array => [
                Form::make(route('oriel-deferred.store', absolute: false))
                    ->submitLabel('Save')
                    ->schema([
                        Select::make('billing')
                            ->label('Billing')
                            ->options(['monthly' => 'Monthly', 'annual' => 'Annual'])
                            ->default('monthly')
                            ->live(),
                        // Visible only on the annual branch, decided server side. A deferred
                        // region's form first renders on the second request, so a seed built from
                        // anything request-shaped would show here.
                        TextInput::make('purchase_order')
                            ->label('Purchase order')
                            ->helperText('Annual billing only.')
                            ->visible(fn (Get $get): bool => $get('billing') === 'annual'),
                    ]),
            ]),

            self::SAVE_REGION => DeferredRegion::make(fn (): array => [
                OrielWorkspaceSettingsPage::form(OrielWorkspaceSettingsPage::setting()),
            ]),
        ];
    }

    /**
     * Two views, declared inline rather than stored: this page pins applying a view inside a
     * deferred region, and saving and deleting have their own demo on the members table.
     *
     * @return array<SavedView>
     */
    private static function views(): array
    {
        return [
            SavedView::make('active-first', 'Active, richest first')
                ->parameters(['filter' => ['status' => 'active'], 'sort' => '-budget']),

            SavedView::make('by-name', 'By name')
                ->parameters(['sort' => 'name']),
        ];
    }
}
