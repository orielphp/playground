<?php

namespace App\Pages;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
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
 * ADR-0051 D2/D6: the filter placement gallery.
 *
 * Nine tables, one per live `FiltersLayout` case, each carrying the SAME two
 * filters so the only difference between them is where the filter form renders.
 * That is the point of putting them on one page: a placement is a geometry
 * claim, and nine claims are only comparable side by side.
 *
 * The first filter is the ADR-0051 D1 shape, a filter carrying real schema: a
 * from/to range over an ADR-0028 `Grid`. It is deliberately built from the
 * ordinary layout vocabulary rather than anything filter-specific, because
 * "a filter form is a form" is the whole decision D1 made.
 *
 * Every table declares its own `queryStringIdentifier()` (ADR-0037 T1). Nine
 * tables on one page is exactly the collision that record exists to close, and
 * it makes each placement's filter state independently addressable, which is
 * what lets a browser test open one placement's form without disturbing the
 * other eight.
 */
class OrielFilterPlacementPage extends Page
{
    protected static ?string $title = 'Oriel Filter Placement';

    /**
     * The nine live placements, in the order a reader meets them: the two boxed
     * ones Oriel already had chrome for, then the always-visible family, then
     * the width-bounded side blocks. `FiltersLayout::Hidden` is absent because
     * Oriel does not reproduce it (it is inert in v5).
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
            ['id' => 'below', 'layout' => FiltersLayout::BelowContent, 'heading' => 'Below content', 'description' => 'After the pagination bar, inside the table container. v5 renders no trigger for this one, and neither does Oriel.'],
            ['id' => 'before', 'layout' => FiltersLayout::BeforeContent, 'heading' => 'Before content', 'description' => 'A width-bounded block before the table rather than a full-width one. This is the layout that makes filtersFormWidth() mean something.'],
            ['id' => 'before-collapsed', 'layout' => FiltersLayout::BeforeContentCollapsible, 'heading' => 'Before content, collapsible', 'description' => 'The same side block behind a toggle.'],
            ['id' => 'after', 'layout' => FiltersLayout::AfterContent, 'heading' => 'After content', 'description' => 'A width-bounded block after the whole table container.'],
            ['id' => 'after-collapsed', 'layout' => FiltersLayout::AfterContentCollapsible, 'heading' => 'After content, collapsible', 'description' => 'The same, behind a toggle.'],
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
     * One table per placement. Only the layout differs, plus the two controls
     * that are layout-dependent by v5's own reading: `filtersFormColumns()` is
     * meaningful wherever the form is laid out as a grid, and
     * `filtersFormWidth()` only where the form sits in a bounded box, which is
     * why the always-visible three are not given one. Oriel REFUSES a width
     * there rather than accepting it and doing nothing, which is what v5 does.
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
                // The ADR-0051 D1 schema filter. Its query closure runs on every
                // request, blank state included, which is v5's reading, so the
                // guard for "no dates chosen" is the closure's own job.
                Filter::make('registered')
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
                    // ADR-0097 D2: a schema filter has no option vocabulary, so
                    // v5 gives it no chip until its author writes one. Keyed by
                    // field, so each chip removes only its own end of the range.
                    ->indicateUsing(fn (array $data): array => array_filter([
                        'from' => isset($data['from']) ? 'Registered from '.Carbon::parse($data['from'])->toFormattedDateString() : null,
                        'to' => isset($data['to']) ? 'Registered until '.Carbon::parse($data['to'])->toFormattedDateString() : null,
                    ])),
                SelectFilter::make('role')->options(['admin' => 'Admin', 'member' => 'Member'])->multiple(),
            ])
            ->paginationPageOptions([5, 10])
            ->defaultPaginationPageOption(5);

        if (in_array($layout, [FiltersLayout::AboveContent, FiltersLayout::AboveContentCollapsible, FiltersLayout::BelowContent], true)) {
            // The always-visible family lays its controls out in a grid, and v5
            // ramps that count by breakpoint. Set explicitly here so the demo
            // shows the control rather than only its default.
            return $table->filtersLayout($layout)->filtersFormColumns(['default' => 1, 'sm' => 2]);
        }

        if ($layout === FiltersLayout::Dropdown) {
            // The default, set explicitly so the demo reads as a deliberate
            // choice. It carries no width, which is what every table shipped
            // before this record looked like.
            //
            // ADR-0094 rides the DEFAULT placement, deliberately: the chrome
            // family is about the trigger and the two words around the form, so
            // it belongs on the one layout every author meets first. The other
            // eight tables carry none of it, which makes them the control.
            return $table
                ->filtersLayout($layout)
                ->filtersTriggerAction(fn (FiltersTrigger $trigger): FiltersTrigger => $trigger
                    ->label('Narrow this down')
                    ->icon('funnel'))
                ->filtersApplyAction(fn (string $default): string => 'Save filters to table')
                ->filtersRemoveAllAction(fn (string $default): string => 'Start over');
        }

        return $table->filtersLayout($layout)->filtersFormWidth(Width::TwoExtraLarge);
    }
}
