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
 * ADR-0070 D5: the interplay cells, on one page.
 *
 * A deferred region is a region that arrives late, and the question this page
 * exists to answer is whether "late" breaks anything that already worked inside
 * one. Three machineries are put inside deferred regions here, each chosen
 * because it has a reason to care WHEN its nodes appear:
 *
 * - A TABLE WITH SAVED VIEWS (ADR-0069). A view is expanded SERVER side inside
 *   `tableState()`, so the question is whether the deferred region's own request
 *   still carries the `?view=` that the first paint was asked for. It does,
 *   because a partial reload visits the same URL; this pins it rather than
 *   assuming it.
 * - A REACTIVE FORM (ADR-0048). Its first-render seed is built when the form
 *   serializes, which for a deferred region is the SECOND request rather than
 *   the first. Nothing about the seed depends on which request that is, and this
 *   is where that stops being an argument and becomes a test.
 * - A NON-NAVIGATING SAVE (ADR-0068). Reused verbatim from its own demo rather
 *   than restated, because the point is that the identical form behaves
 *   identically inside a deferred region: it posts its own body to its own
 *   endpoint and consults no region at all.
 *
 * All three regions are LOAD triggered. The visible trigger has its own demo on
 * the dashboard, and using it here would mean every assertion had to scroll
 * first for reasons that have nothing to do with what is being asserted.
 */
class OrielDeferredPage extends Page
{
    protected static ?string $title = 'Oriel Deferred Regions';

    /**
     * The region name IS the table's query-string identity (ADR-0039 R2), which
     * is why this constant is used in three places and spelled once.
     */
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
                // 26rem is MEASURED rather than guessed: the arrived table
                // block is 420px, and a hint that under-reserves lets the page
                // jump on arrival exactly as one that reserves nothing does. The
                // visual review caught the first draft's 18rem doing that.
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
                        // Visible only on the annual branch, decided server side.
                        // A deferred region's form reaches its first render on
                        // the SECOND request, so if the seed were built from
                        // anything request-shaped this is where it would show.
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
     * Two views, declared inline rather than stored. This page pins APPLYING a
     * view inside a deferred region, and applying is a read: the save and delete
     * affordances have their own demo on the members table and adding them here
     * would be a second copy of a shipped surface for no new assertion.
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
