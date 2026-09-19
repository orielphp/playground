<?php

namespace App\Pages;

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Callout;
use Oriel\Oriel\Schema\Components\EmptyState;
use Oriel\Oriel\Schema\Components\Flex;
use Oriel\Oriel\Schema\Components\Icon;
use Oriel\Oriel\Schema\Components\Image;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Components\UnorderedList;

/**
 * ADR-0086: the container chrome, and the two things that consume it.
 *
 * The page is deliberately small. Each section below exists because a browser
 * can see something the unit suites cannot — a collapse trigger's COMPUTED
 * accessible name with an icon in the header, a divider that runs the full
 * width of a container rather than stopping at a gap, and a callout that
 * announces its status to a screen reader and to nobody else.
 */
class OrielContainerChromePage extends Page
{
    protected static ?string $title = 'Container chrome';

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            // THE SECTION'S OWN FALSIFIER, painted so it can be measured.
            // ADR-0028 L5 ties the collapse trigger's accessible name to the
            // heading, and the gap read asked whether a header icon forces
            // that naming to be restructured. This is the section the browser
            // suite reads that name off.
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
                // Filament's `footerActions()` plus its alignment, expressed
                // as the composition that replaces them. It is on the demo
                // because the alignment needs room to work, and a footer
                // region that shrink-wraps its child silently takes it away.
                ->footer([
                    Flex::make([
                        Action::make('Cancel delivery')->url('/oriel-container-chrome')->grow(false),
                    ])->align('end'),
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
                    // The elected shape: status() takes any string. This one is
                    // the consumer's own name for the largest variant it has,
                    // and Oriel ships no alias for it — it renders, uncoloured
                    // and unannounced, which is v5's behaviour too.
                    Callout::make('An unrecognised status still renders')
                        ->description('No colour, no default icon, no announcement.')
                        ->status('error')
                        ->key('callout-custom-status'),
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
                            ])->align('end'),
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

            // THE PRIMES, and the naming inversion is the thing to look at: a
            // bare icon is NAMED where an icon beside words is hidden.
            Section::make('The stateless primes')
                ->description('An icon, an image and a list, none of them bound to a record')
                ->key('chrome-primes')
                ->schema([
                    Icon::make('circle-check')->color('success')->size('lg')->label('Paid')->key('prime-icon'),
                    Icon::make('circle-alert')->color('warning')->size('lg')->key('prime-icon-decorative'),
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
