<?php

namespace App\Pages;

use App\Models\Project;
use App\Models\SavedView as AppSavedView;
use App\Models\Task;
use App\Models\User;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Columns\ToggleColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Stat;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Tabs;
use Oriel\Oriel\Schema\Components\Tabs\Tab;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Configurations\SavedView;
use Oriel\Oriel\Schema\Filters\SelectFilter;

/**
 * Deferred loading without a region. The projects table defers its records: its header, search,
 * filters and views paint with the page, and its rows arrive on a second request through the
 * table's own state visit. The sections further down defer until they scroll into view.
 *
 * The rest of the page re-renders the envelope in the ways a deferred node could break: a reactive
 * form re-evaluates it, a bulk action and a saved view's save re-render it through a full visit, a
 * cell edit never re-renders it, and the feed region polls it.
 */
class OrielDeferLoadingPage extends Page
{
    protected static ?string $title = 'Oriel Deferred Loading';

    protected static ?string $navigationLabel = 'Defer loading';

    protected static ?string $navigationIcon = 'loader';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 100;

    /** The region name is the feed table's query-string identity. */
    public const string FEED_REGION = 'feed';

    /** The saved-view store's key for this table, beside the members table's own. */
    public const string VIEWS_TABLE_KEY = 'defer-projects';

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Heading::make('Deferred loading')->level(1),

            Text::make('The projects table paints its header, search and filters at once and fetches its rows on a second request. The sections further down wait until they scroll into view.'),

            Form::make(route('oriel-defer-loading.store', absolute: false))
                ->submitLabel('Save')
                ->schema([
                    Select::make('scope')
                        ->label('Report scope')
                        ->options(['all' => 'All projects', 'featured' => 'Featured only'])
                        ->default('all')
                        ->live(),
                    TextInput::make('reason')
                        ->label('Why featured only?')
                        ->visible(fn (Get $get): bool => $get('scope') === 'featured'),
                    // Counted when the form is built with this scope chosen, so first paint runs
                    // no project query; a project featured by someone else changes this form on
                    // the next rebuild, the case where a form must ask for itself again rather
                    // than keep what it drew.
                    Text::make()
                        ->content(fn (): string => sprintf(
                            '%d of %d projects are featured.',
                            Project::query()->where('is_featured', true)->count(),
                            Project::query()->count(),
                        ))
                        ->visible(fn (Get $get): bool => $get('scope') === 'featured'),
                ]),

            self::projectsTable(),

            Section::make('Recent tasks')
                ->description('An eager region whose table defers its own records and polls once they arrive.')
                ->schema([Region::make(self::FEED_REGION)]),

            Section::make('Portfolio totals')
                ->key('portfolio-totals')
                ->description('Counted when this section scrolls into view.')
                ->deferLoading()
                ->schema([
                    Grid::make(3)->schema([
                        Stat::make('Projects', fn (): int => Project::query()->count()),
                        Stat::make('Featured', fn (): int => Project::query()->where('is_featured', true)->count()),
                        Stat::make('Open tasks', fn (): int => Task::query()->where('done', false)->count()),
                    ]),
                ]),

            Tabs::make('Portfolio detail')->tabs([
                Tab::make('Overview')->schema([
                    Text::make('Choose the budget tab to load its figures. Nothing in it is counted until then.'),
                ]),
                Tab::make('Budget')
                    ->deferLoading()
                    ->schema([
                        Grid::make(2)->schema([
                            Stat::make('Total budget', fn (): string => number_format((float) Project::query()->sum('budget'))),
                            Stat::make('Largest budget', fn (): string => number_format(is_numeric($largest = Project::query()->max('budget')) ? (float) $largest : 0.0)),
                        ]),
                    ]),
                Tab::make('Open work')
                    ->badge(fn (): int => Task::query()->where('done', false)->count())
                    ->lazyLoadedBadge()
                    ->schema([
                        Text::make('The badge above is counted on a second request, after the page has drawn.'),
                    ]),
            ]),
        ];
    }

    /**
     * @return array<string, callable(): array<Component>>
     */
    protected function regions(): array
    {
        return [
            self::FEED_REGION => fn (): array => [
                Table::make('feed')
                    ->queryStringIdentifier(self::FEED_REGION)
                    ->query(Task::query()->latest('id'))
                    ->columns([
                        TextColumn::make('title')->label('Task'),
                        TextColumn::make('done')->label('Done')->formatStateUsing(fn (mixed $state): string => $state ? 'Yes' : 'No'),
                    ])
                    ->paginationPageOptions([5, 10])
                    ->defaultPaginationPageOption(5)
                    ->pollingInterval('5s')
                    ->deferLoading(),
            ],
        ];
    }

    /**
     * The projects table, shared with the saved-view store so the route that validates a view
     * reads the declaration the page rendered.
     */
    public static function projectsTable(): Table
    {
        return Table::make('projects')
            ->heading('Projects')
            ->query(Project::query())
            ->columns([
                TextColumn::make('name')->label('Project')->sortable()->searchable(),
                TextColumn::make('status')->label('Status')->sortable()->badge(),
                TextColumn::make('budget')->label('Budget')->sortable(),
                // The cell edit never navigates: a loaded table stays loaded while a cell saves.
                ToggleColumn::make('is_featured')
                    ->label('Featured')
                    ->name('is_featured')
                    ->alignCenter()
                    ->updateStateUsing('/oriel-projects/{key}/cell', 'patch'),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options([
                    'planned' => 'Planned',
                    'active' => 'Active',
                    'done' => 'Done',
                ]),
            ])
            ->toolbarActions([
                BulkAction::make('Mark reviewed')->action(route('oriel-defer-loading.reviewed', absolute: false)),
            ])
            ->savedViews(self::savedViews())
            ->saveViewUsing(route('oriel-defer-loading.views', absolute: false))
            ->authorizeSavedViewsUsing(fn (?User $viewer): bool => $viewer !== null)
            ->paginationPageOptions([5, 10])
            ->deferLoading();
    }

    /**
     * One declared view plus the reader's stored ones.
     *
     * @return array<SavedView>
     */
    private static function savedViews(): array
    {
        $viewer = request()->user();

        return [
            SavedView::make('richest', 'Richest first')->parameters(['sort' => '-budget']),
            ...AppSavedView::query()
                ->visibleTo(self::VIEWS_TABLE_KEY, $viewer instanceof User ? $viewer : null)
                ->get()
                ->map(fn (AppSavedView $view): SavedView => $view->toOriel())
                ->all(),
        ];
    }
}
