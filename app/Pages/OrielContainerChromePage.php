<?php

namespace App\Pages;

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Callout;
use Oriel\Oriel\Schema\Components\EmptyState;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Flex;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Icon;
use Oriel\Oriel\Schema\Components\Image;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Components\UnorderedList;

/**
 * The container chrome and the two things that consume it. Each section exists because a browser
 * sees what the unit suites cannot: a collapse trigger's computed accessible name with an icon in
 * the header, a divider spanning the container's full width, and a callout that announces its
 * status only to a screen reader.
 */
class OrielContainerChromePage extends Page
{
    protected static ?string $title = 'Container chrome';

    protected static ?string $navigationLabel = 'Chrome';

    protected static ?string $navigationIcon = 'panels-top-left';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 400;

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            // The section whose collapse trigger's accessible name the browser suite reads, with
            // an icon in the header, which must not change that name.
            Section::make('Delivery')
                ->description('Where this order is going')
                ->icon('info')
                ->iconColor('info')
                ->collapsible()
                ->headerActions([
                    Action::make('Reschedule')->url('/oriel-container-chrome'),
                ])
                ->key('chrome-collapsible')
                ->schema([
                    Text::make('Ships on Tuesday, arrives on Thursday.'),
                ])
                // v5's `footerActions()` and its alignment, as the composition that replaces them.
                // It needs room to work, and a footer region that shrink-wraps its child would
                // take the alignment away.
                ->footer([
                    Flex::make([
                        Action::make('Cancel delivery')->url('/oriel-container-chrome')->grow(false),
                    ])->alignment('end'),
                ]),

            // A field in the after-header region, which the browser suite measures at phone width:
            // the region wraps under the title block instead of squeezing it.
            Form::make()->schema([
                Section::make('Reporting period')
                    ->description('Figures on this page cover the period picked here')
                    ->afterHeader([
                        Select::make('period')
                            ->label('Period')
                            ->hiddenLabel()
                            ->options(['week' => 'Last week', 'month' => 'Last month'])
                            ->extraFieldWrapperAttributes(['class' => 'w-56']),
                    ])
                    ->key('chrome-after-header')
                    ->schema([
                        Text::make('Totals for the chosen period.'),
                    ]),
            ]),

            Section::make('Recent activity')
                ->compact()
                ->secondary()
                ->divided()
                ->key('chrome-divided')
                ->schema([
                    Text::make('Invoice paid'),
                    Text::make('Plan changed'),
                    Text::make('Seat added'),
                ]),

            Section::make('No surface of its own')
                ->description('contained(false) leaves the heading and content on the page')
                ->contained(false)
                ->key('chrome-uncontained')
                ->schema([
                    Text::make('Nothing is drawn around this.'),
                    Callout::make('Still a callout')
                        ->description('A callout keeps its own surface inside an uncontained section.')
                        ->info()
                        ->key('chrome-nested-callout'),
                ]),

            Section::make('Callout statuses')
                ->description('Each status colours the callout, picks its icon, and announces itself to a screen reader')
                ->key('chrome-callouts')
                ->schema([
                    Callout::make('Everything is up to date')->success()->key('callout-success'),
                    Callout::make('Your plan renews tomorrow')->info()->key('callout-info'),
                    Callout::make('Check the delivery window')
                        ->description('This order ships outside the usual window.')
                        ->warning()
                        ->key('callout-warning'),
                    Callout::make('The last payment failed')->danger()->key('callout-danger'),
                ]),

            Section::make('A callout that asks for something')
                ->key('chrome-callout-regions')
                ->schema([
                    Callout::make('Two seats are unassigned')
                        ->description('Assign them before the billing period closes.')
                        ->warning()
                        ->actions([
                            Flex::make([
                                Action::make('Assign seats')->url('/oriel-container-chrome')->grow(false),
                            ])->alignment('end'),
                        ])
                        ->controls([
                            Action::make('Dismiss')->url('/oriel-container-chrome'),
                        ])
                        ->key('callout-regions'),
                ]),

            // The chrome's second consumer. `compact()` here turns the block on
            // its side rather than tightening it, which is a different layout
            // from the section's compact and is why both are on the page.
            Section::make('Empty states')
                ->key('chrome-empty-states')
                ->schema([
                    EmptyState::make('No invoices yet')
                        ->description('Invoices appear here once an order ships.')
                        ->icon('inbox')
                        ->iconColor('info')
                        ->contained(false)
                        ->footer([
                            Action::make('Create an invoice')->url('/oriel-container-chrome')->grow(false),
                        ])
                        ->key('empty-state-full'),
                    EmptyState::make('No reminders')
                        ->description('Nothing is scheduled.')
                        ->icon('calendar')
                        ->compact()
                        ->contained(false)
                        ->key('empty-state-compact'),
                ]),

            // The stateless primes. Note the naming inversion: a bare icon is named, where an icon
            // beside words is hidden.
            Section::make('The stateless primes')
                ->description('An icon, an image and a list, none of them bound to a record')
                ->key('chrome-primes')
                ->schema([
                    Icon::make('circle-check')->color('success')->size('lg')->label('Paid')->key('prime-icon'),
                    Icon::make('circle-alert')->color('warning')->size('lg')->key('prime-icon-decorative'),
                    Icon::make('info')->color('primary')->size('lg')->label('Primary')->key('prime-icon-primary'),
                    Text::make('Quoted in the primary colour')->color('primary')->key('prime-text-primary'),
                    Image::make('/favicon.svg', 'The Oriel mark')->imageSize(48)->key('prime-image'),
                    UnorderedList::make([
                        Text::make('Ships on Tuesday'),
                        Text::make('Arrives on Thursday')->icon('info')->iconSize('sm'),
                        Text::make('ORD-4821')->fontFamily('mono')->copyMessage('Reference copied'),
                        Text::make('Handle with care')->color('danger')->weight('bold')->tooltip('Marked fragile'),
                    ])->key('prime-list'),
                ]),
        ];
    }
}
