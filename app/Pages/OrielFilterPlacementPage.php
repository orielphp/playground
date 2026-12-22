<?php

namespace App\Pages;

use App\Models\User;
use App\Support\DateChip;
use Illuminate\Database\Eloquent\Builder;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Configurations\FiltersTrigger;
use Oriel\Oriel\Schema\Enums\FiltersLayout;
use Oriel\Oriel\Schema\Enums\Width;
use Oriel\Oriel\Schema\Filters\Filter;
use Oriel\Oriel\Schema\Filters\SelectFilter;

/**
 * The filter placement gallery: twelve tables, one per `FiltersLayout` case (AboveContent three times: with a widened filter and with an arranged form) plus Hidden,
 * each with the same two filters, so the only difference is where the filter form renders. A placement is a geometry
 * claim, and twelve are only comparable side by side.
 *
 * The first filter carries real schema, a from/to range over a `Grid`, built from the ordinary
 * layout vocabulary because a filter form is a form. Every table declares its own
 * `queryStringIdentifier()`, so twelve tables on one page do not collide and a test can open one
 * placement without disturbing the others.
 */
class OrielFilterPlacementPage extends Page
{
    protected static ?string $title = 'Oriel Filter Placement';

    protected static ?string $navigationLabel = 'Filters';

    protected static ?string $navigationIcon = 'funnel';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 100;

    /**
     * The twelve placements in reading order: the two boxed ones, the always-visible family,
     * then the width-bounded side blocks, then Hidden, which draws no form at all.
     *
     * @return list<array{id: string, layout: FiltersLayout, heading: string, description: string}>
     */
    private function placements(): array
    {
        return [
            ['id' => 'dropdown', 'layout' => FiltersLayout::Dropdown, 'heading' => 'Dropdown', 'description' => 'The default: the filter form lives in a popover behind the toolbar trigger.'],
            ['id' => 'modal', 'layout' => FiltersLayout::Modal, 'heading' => 'Modal', 'description' => 'The same form in a dialog, for a filter set too large for a popover.'],
            ['id' => 'above', 'layout' => FiltersLayout::AboveContent, 'heading' => 'Above content', 'description' => 'Always visible between the header region and the toolbar. Deferred Apply is now visible state: the fields hold what you typed, the chips and the rows hold what you applied.'],
            ['id' => 'above-collapsed', 'layout' => FiltersLayout::AboveContentCollapsible, 'heading' => 'Above content, collapsible', 'description' => 'The same block behind its own toggle rather than the toolbar trigger.'],
            ['id' => 'spanned', 'layout' => FiltersLayout::AboveContent, 'heading' => 'Above content, one filter widened', 'description' => 'columnSpan(2) on the date range, in a form of four columns from lg.'],
            ['id' => 'arranged', 'layout' => FiltersLayout::AboveContent, 'heading' => 'Above content, arranged', 'description' => 'filtersFormSchema() puts the date range in a section of its own, and columnStart() starts the role filter on the second column.'],
            ['id' => 'below', 'layout' => FiltersLayout::BelowContent, 'heading' => 'Below content', 'description' => 'After the pagination bar, inside the table container. v5 renders no trigger for this one, and neither does Oriel.'],
            ['id' => 'before', 'layout' => FiltersLayout::BeforeContent, 'heading' => 'Before content', 'description' => 'A width-bounded block before the table rather than a full-width one. This is the layout that makes filtersFormWidth() mean something.'],
            ['id' => 'before-collapsed', 'layout' => FiltersLayout::BeforeContentCollapsible, 'heading' => 'Before content, collapsible', 'description' => 'The same side block behind a toggle.'],
            ['id' => 'after', 'layout' => FiltersLayout::AfterContent, 'heading' => 'After content', 'description' => 'A width-bounded block after the whole table container.'],
            ['id' => 'after-collapsed', 'layout' => FiltersLayout::AfterContentCollapsible, 'heading' => 'After content, collapsible', 'description' => 'The same, behind a toggle.'],
            ['id' => 'hidden', 'layout' => FiltersLayout::Hidden, 'heading' => 'Hidden', 'description' => 'No filter control at all. The filters still apply from the address, so the chips show: try ?hidden[filter][role][values][]=admin.'],
        ];
    }

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return array_map(
            fn (array $placement): Component => Section::make($placement['heading'])
                ->description($placement['description'])
                ->schema([$this->table($placement['id'], $placement['layout'])]),
            $this->placements(),
        );
    }

    /**
     * One table per placement. Beyond the layout, only the two layout-dependent controls vary:
     * `filtersFormColumns()` applies wherever the form is a grid, and `filtersFormWidth()` only
     * where it sits in a bounded box, so the always-visible three get none. Oriel refuses a width
     * there, where v5 accepts it and does nothing.
     */
    private function table(string $id, FiltersLayout $layout): Table
    {
        $table = Table::make("placement-{$id}")
            ->queryStringIdentifier($id)
            ->query(User::query())
            ->columns([
                TextColumn::make('name')->sortable(),
                TextColumn::make('role')->badge(),
                TextColumn::make('created_at')->label('Registered')->date('M j, Y'),
            ])
            ->filters([
                $this->registeredFilter(),
                SelectFilter::make('role')->options(['admin' => 'Admin', 'member' => 'Member'])->multiple(),
            ])
            ->paginationPageOptions([5, 10])
            ->defaultPaginationPageOption(5);

        if ($id === 'spanned') {
            // One filter widened across two of the four columns, the docs' columnSpan() example.
            return $table
                ->filters([$this->registeredFilter()->columnSpan(2), SelectFilter::make('role')->options(['admin' => 'Admin', 'member' => 'Member'])->multiple()])
                ->filtersLayout($layout)
                ->filtersFormColumns(['default' => 1, 'sm' => 2, 'lg' => 4]);
        }

        if ($id === 'arranged') {
            return $table
                ->filters([
                    $this->registeredFilter(),
                    SelectFilter::make('role')->options(['admin' => 'Admin', 'member' => 'Member'])->multiple()->columnStart(['lg' => 2]),
                ])
                ->filtersLayout($layout)
                ->filtersFormColumns(['default' => 1, 'lg' => 3])
                ->filtersFormSchema(fn (array $filters): array => [
                    Section::make('Arranged by the author')->schema([$filters['registered']])->columnSpanFull(),
                ]);
        }

        if (in_array($layout, [FiltersLayout::AboveContent, FiltersLayout::AboveContentCollapsible, FiltersLayout::BelowContent], true)) {
            // The always-visible family lays its controls out in a grid, and v5
            // ramps that count by breakpoint. Set explicitly here so the demo
            // shows the control rather than only its default.
            return $table->filtersLayout($layout)->filtersFormColumns(['default' => 1, 'sm' => 2]);
        }

        if ($layout === FiltersLayout::Dropdown) {
            // The default, set explicitly so it reads as a choice, and with no width. The trigger
            // chrome members ride this placement, the one every author meets first; the other
            // eight tables carry none, which makes them the control.
            return $table
                ->filtersLayout($layout)
                ->filtersFormMaxHeight('24rem')
                ->filtersTriggerAction(fn (FiltersTrigger $trigger): FiltersTrigger => $trigger
                    ->label('Narrow this down')
                    ->icon('funnel'))
                ->filtersApplyAction(fn (string $default): string => 'Save filters to table')
                ->filtersRemoveAllAction(fn (string $default): string => 'Start over');
        }

        if ($layout === FiltersLayout::Hidden) {
            return $table->filtersLayout($layout);
        }

        return $table->filtersLayout($layout)->filtersFormWidth(Width::TwoExtraLarge);
    }

    /**
     * The schema filter, shared by every placement. Its query closure runs on every request, blank
     * state included, as in v5, so guarding "no dates chosen" is the closure's job.
     */
    private function registeredFilter(): Filter
    {
        return Filter::make('registered')
            ->label('Registered between')
            ->schema([
                Grid::make()->columns(2)->schema([
                    DatePicker::make('from')->label('From'),
                    DatePicker::make('to')->label('To'),
                ]),
            ])
            ->query(function (Builder $query, array $data): Builder {
                if (($data['from'] ?? null) !== null) {
                    $query = $query->whereDate('created_at', '>=', $data['from']);
                }

                if (($data['to'] ?? null) !== null) {
                    $query = $query->whereDate('created_at', '<=', $data['to']);
                }

                return $query;
            })
            // A schema filter has no option vocabulary, so v5 gives it no chip until its
            // author writes one. Keyed by field, so each chip removes only its own end of
            // the range.
            // The query string is the reader's: a value that is not a date draws no chip.
            ->indicateUsing(fn (array $data): array => array_filter([
                'from' => DateChip::label('Registered from ', $data['from'] ?? null),
                'to' => DateChip::label('Registered until ', $data['to'] ?? null),
            ]));
    }
}
