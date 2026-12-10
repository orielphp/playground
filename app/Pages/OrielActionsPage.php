<?php

namespace App\Pages;

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Fields\Checkbox;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\TagsInput;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Flex;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Components\Wizard\Step;
use Oriel\Oriel\Schema\Enums\Width;

class OrielActionsPage extends Page
{
    protected static ?string $title = 'Oriel Actions';

    protected static ?string $navigationLabel = 'Actions';

    protected static ?string $navigationIcon = 'mouse-pointer-click';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 300;

    /** The per-channel action as the page and its handler both build it, arguments aside. */
    public static function notifyBy(): Action
    {
        return Action::make('Notify')->action(route('oriel-actions.notify-by', absolute: false));
    }

    /** A note modal whose second submit keeps it open and tells the handler so. */
    public static function newNote(): Action
    {
        $note = Action::make('New note')
            ->key('new-note')
            ->action(route('oriel-actions.note', absolute: false))
            ->modalHeading('New note')
            ->modalSubmitActionLabel('Save note')
            ->schema([TextInput::make('body')->label('Note')->required()]);

        return $note->extraModalFooterActions([
            $note->makeModalSubmitAction('createAnother', arguments: ['another' => true])->label('Save and add another')->keepOpen(),
        ]);
    }

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            // sticky(), on the composition that replaced v5's Actions node. The page is long enough
            // that the row is out of view for most of it, the only case the member can be seen in.
            Flex::make([
                // A label of its own: the page pins several actions by name, and a second button
                // with the same name makes those selectors ambiguous.
                Action::make('Notify from anywhere')
                    ->action(route('oriel-actions.notify', absolute: false)),
            ])
                ->alignment('end')
                ->sticky(),

            Section::make('Actions')
                ->schema([
                    Text::make('Trigger a server action. Each button posts to a route that flashes a notification and redirects back.'),
                    Action::make('Send test notification')
                        ->action(route('oriel-actions.notify', absolute: false)),
                    // Three trigger chrome members on one control, so a reader sees them compose.
                    // outlined() keeps the colour, as v5's does. The shortcut fires the same click
                    // handler as the button, so there is one dispatch path.
                    Action::make('Send info notification')
                        ->action(route('oriel-actions.info', absolute: false))
                        ->color('success')
                        ->badge('new')
                        ->badgeColor('info')
                        ->keyBindings('mod+i'),
                    Action::make('Reset demo data')
                        ->action(route('oriel-actions.reset', absolute: false))
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalHeading('Reset demo data?')
                        ->modalDescription('This permanently clears the demo records and cannot be undone.')
                        ->modalSubmitActionLabel('Reset')
                        ->modalCancelActionLabel('Keep data')
                        // A page-level visible() closure, read at serialization, omits this
                        // action's whole node when false.
                        ->visible(fn () => config('playground.enable_reset_demo_data')),
                    Text::make('The same actions collect behind one trigger off a table, proving a group is not tied to a row.'),
                    ActionGroup::make([
                        // A group item's key binding answers as selecting it would, menu closed
                        // or open, as v5's grouped action binds its own list item.
                        Action::make('Send test notification')
                            ->action(route('oriel-actions.notify', absolute: false))
                            ->keyBindings('mod+shift+e'),
                        ActionGroup::make([
                            Action::make('Reset demo data')
                                ->action(route('oriel-actions.reset', absolute: false))
                                ->color('danger')
                                ->requiresConfirmation()
                                ->modalHeading('Reset demo data?')
                                ->modalDescription('This permanently clears the demo records and cannot be undone.')
                                ->modalSubmitActionLabel('Reset')
                                ->modalCancelActionLabel('Keep data')
                                // A confirmation draws its content and footer actions, as v5's
                                // modal does for any action.
                                ->modalContent([Text::make('Projects, tasks and users go back to the seeded set.')])
                                ->extraModalFooterActions([
                                    Action::make('Back to the check page')->url('/oriel-check')->color('gray'),
                                ]),
                        ])->label('Danger zone')->extraAttributes(['data-testid' => 'bagged-submenu', 'data-demo-bag' => 'submenu']),
                    ])->label('More actions')->extraAttributes(['data-testid' => 'bagged-group', 'data-demo-bag' => 'group']),
                ]),
            // v5's arguments: one route and one handler for every instance, each button
            // carrying its own channel, sealed to the route so a reader cannot point it elsewhere.
            // The note's second submit posts its own arguments over the modal's.
            Section::make('Arguments')
                ->description('One handler for every instance, and a second submit that says which it was')
                ->schema([
                    Text::make('Each button below is the same action built once per channel. Its channel rides the request sealed by the server, and the one handler reads it back.'),
                    Flex::make(array_map(
                        fn (string $channel, string $label): Action => self::notifyBy()
                            ->label('Notify by '.$label)
                            ->key('notify-by-'.$channel)
                            ->color('gray')
                            ->grow(false)
                            ->arguments(['channel' => $channel]),
                        ['email', 'sms'],
                        ['email', 'text message'],
                    )),
                    self::newNote(),
                ]),
            Section::make('Notifications')
                ->description('The ADR-0035 breadth: actions in a toast, a persistent toast, an icon, and a predictable id')
                ->schema([
                    Text::make('A toast can carry up to two actions, and they are real Action nodes: the confirming one below opens the same hoisted dialog a row action does, and firing either dismisses its toast so the handler\'s own notification stands alone.'),
                    // outlined() goes here rather than on the success action beside it, because
                    // two tests measure that action by its solid success surface, which an outline
                    // removes.
                    Action::make('Notify with actions')
                        ->action(route('oriel-actions.notify-with-actions', absolute: false))
                        ->outlined(),
                    Text::make('A persistent toast stays until it is dismissed, and icon() draws from the renderer\'s curated registry rather than the status glyph.'),
                    Action::make('Notify persistently with an icon')
                        ->action(route('oriel-actions.notify-persistent', absolute: false))
                        ->color('gray'),
                    Text::make('Two sends under one predictable id: the second replaces the toast in place instead of stacking a second one.'),
                    Action::make('Notify twice under one id')
                        ->action(route('oriel-actions.notify-replace', absolute: false))
                        ->color('gray'),
                ]),
            // What a non-visit call does when it fails. The prefill fetch is demonstrated here;
            // the options fetch has its pair on the form page, where a Select can host it.
            Section::make('Non-visit failure semantics')
                ->description('A modal prefill fetch that cannot succeed, and what it says about why')
                ->schema([
                    Text::make('A prefill fetch that comes back 401 or 419 has not been rejected, it has not been seen. The modal still shows its fetch-error state, because the form genuinely has no values, and a toast now says which failure it was instead of leaving an expired session looking like a broken endpoint.'),
                    Action::make('Open a modal whose prefill expires')
                        ->action(route('oriel-actions.notify', absolute: false))
                        ->prefill(route('oriel-actions.failing', ['status' => 401], absolute: false))
                        ->modalHeading('Edit the thing')
                        ->schema([
                            TextInput::make('name')->label('Name'),
                        ]),
                    Action::make('Open a modal whose prefill is throttled')
                        ->action(route('oriel-actions.notify', absolute: false))
                        ->prefill(route('oriel-actions.failing', ['status' => 429], absolute: false))
                        ->modalHeading('Edit the thing')
                        ->color('gray')
                        ->schema([
                            TextInput::make('name')->label('Name'),
                        ]),
                ]),
            // The modal breadth, composed from nodes and flags rather than new modal machinery.
            Section::make('Modal breadth')
                ->description('A slide-over, an arbitrary body, extra footer actions, and the two dismissal opt-outs')
                ->schema([
                    Text::make('Every control here rides the one modal prop and the existing dialog lifecycle. The slide-over swaps the vendored dialog for the vendored sheet, which wraps the same primitive, so the focus trap and the close transition are shared rather than reimplemented.'),
                    Action::make('Open a slide-over')
                        ->action(route('oriel-actions.notify', absolute: false))
                        ->slideOver()
                        ->modalHeading('Edit in a slide-over')
                        ->modalDescription('The same modal contract, anchored to the edge instead of centered.')
                        ->schema([
                            TextInput::make('name')->label('Name'),
                        ]),
                    // Arbitrary schema above and below the form, v5's order. A body of ordinary
                    // nodes replaces v5's Blade view, with no escape hatch and no v-html in the
                    // path.
                    Action::make('Open a modal with its own body')
                        ->action(route('oriel-actions.notify', absolute: false))
                        ->modalHeading('Rotate the API key')
                        ->modalContent([
                            Text::make('Rotating the key invalidates every existing token immediately. Anything still using the old key stops working the moment you confirm.'),
                        ])
                        ->schema([
                            TextInput::make('reason')->label('Reason'),
                        ])
                        ->modalContentFooter([
                            Text::make('The previous key stays visible in the audit log for thirty days.')->color('gray'),
                        ]),
                    // A first field drawn on demand: the date picker's chunk loads as the modal opens, and focus waits for it.
                    Action::make('Schedule a reminder')
                        ->action(route('oriel-actions.notify', absolute: false))
                        ->modalHeading('Schedule a reminder')
                        ->schema([
                            DatePicker::make('remind_on')->label('Remind on'),
                            TextInput::make('note')->label('Note'),
                        ]),
                    // Content with no form is a legal read-only modal, which is how "view a record
                    // in a modal" is expressed.
                    Action::make('Open a read-only modal')
                        ->color('gray')
                        ->modalHeading('About this demo')
                        ->modalContent([
                            Text::make('This modal declares no schema and no action, so it submits nothing. It is content and a close control, which is what makes an Infolist in a modal expressible.'),
                        ]),
                    // A second footer button beside submit, and a dialog that refuses both a
                    // backdrop click and Escape.
                    Action::make('Open an undismissable modal')
                        ->action(route('oriel-actions.notify', absolute: false))
                        ->modalHeading('Finish this first')
                        ->modalDescription('Clicking away and pressing Escape are both refused; use a footer button.')
                        ->closeModalByClickingAway(false)
                        ->closeModalByEscaping(false)
                        ->extraModalFooterActions([
                            Action::make('Save as draft')
                                ->action(route('oriel-actions.notify', absolute: false))
                                ->color('gray'),
                        ])
                        ->schema([
                            TextInput::make('title')->label('Title'),
                        ]),
                    // The modal chrome members on one modal, so they read against each other. The
                    // heading and footer are pinned, which needs a body long enough to scroll,
                    // hence eight fields.
                    Action::make('Open a modal with pinned chrome')
                        ->action(route('oriel-actions.notify', absolute: false))
                        ->modalHeading('Edit every field')
                        ->modalDescription('The heading above and the submit below stay in place while this scrolls.')
                        ->stickyModalHeader()
                        ->stickyModalFooter()
                        ->schema([
                            TextInput::make('one')->label('Field one'),
                            TextInput::make('two')->label('Field two'),
                            TextInput::make('three')->label('Field three'),
                            TextInput::make('four')->label('Field four'),
                            TextInput::make('five')->label('Field five'),
                            TextInput::make('six')->label('Field six'),
                            TextInput::make('seven')->label('Field seven'),
                            TextInput::make('eight')->label('Field eight'),
                        ]),
                    // The two suppressions, on a modal whose body is a report:
                    // there is nothing to submit, and the close button goes so
                    // the only way out is the footer action. Escape still works,
                    // which is what keeps this from being a trap.
                    Action::make('Open a modal with no submit and no close button')
                        ->color('gray')
                        ->modalHeading('Audit trail')
                        ->modalSubmitAction(false)
                        ->modalCloseButton(false)
                        ->modalContent([
                            Text::make('Every change to this project, most recent first. Press Escape to leave.'),
                        ]),
                    // A modal that leaves the page behind it usable: no backdrop, no scroll lock,
                    // no focus trap, so the reader can scroll and click this page while it is
                    // open, which the browser test asserts.
                    Action::make('Open a modal you can click through')
                        ->color('gray')
                        ->modalHeading('Reference')
                        ->modalClickThrough()
                        ->modalSubmitAction(false)
                        ->modalContent([
                            Text::make('This one leaves the page alone. Scroll it, click it, and come back. Escape still closes.'),
                        ]),
                    // Three of the bag's five landing points on one action: the trigger, the
                    // modal's card and the backdrop. Three separate bags for three separate
                    // elements, and the demo asserts they do not cross (a window key must not
                    // appear on the overlay).
                    //
                    // The keys are `data-` hooks, what an author reaches for this channel to write.
                    // The channel is raw and would carry an `onclick` as happily;
                    // docs/advanced/extra-attributes.mdx states the one pattern that abuses it (a
                    // key computed from reader-controlled state).
                    Action::make('Open a modal wearing author attributes')
                        ->color('gray')
                        ->modalHeading('Attributes all the way down')
                        ->modalSubmitAction(false)
                        ->extraAttributes([
                            'data-testid' => 'bagged-trigger',
                            'data-demo-bag' => 'trigger',
                        ])
                        ->extraModalWindowAttributes([
                            'data-testid' => 'bagged-window',
                            'data-demo-bag' => 'window',
                        ])
                        ->extraModalOverlayAttributes([
                            'data-testid' => 'bagged-overlay',
                            'data-demo-bag' => 'overlay',
                        ])
                        ->modalContent([
                            Text::make('The trigger, this card and the dimmed backdrop each carry their own author-supplied attributes. Inspect any of them and look for data-demo-bag.'),
                        ]),
                ]),
            Section::make('Effects that are not about modals')
                ->schema([
                    Text::make('A notification the server can take back (ADR-0065 D3). Send it under an id you chose, and a later request can close that exact toast. It is persistent, because a toast that dismisses itself gives the server nothing to close.'),
                    Action::make('Send the sticky notice')
                        ->action(route('oriel-actions.notify-sticky', absolute: false)),
                    Action::make('Dismiss it from the server')
                        ->action(route('oriel-actions.dismiss-sticky', absolute: false))
                        ->color('gray'),
                    Text::make('A window event (ADR-0065 D2). This one renders nothing at all: it dispatches a DOM CustomEvent so the page\'s own JavaScript can react. Open the console and listen for "oriel-playground:announced" to see it arrive.'),
                    Action::make('Announce to the page')
                        ->action(route('oriel-actions.announce', absolute: false))
                        ->color('gray'),
                    // Literal prefill: prefill() given data instead of a url, so the modal opens
                    // on values the server already knew and fetches nothing. The prefilled row
                    // action on the users table fetches, for comparison.
                    Text::make('A modal prefilled with no round trip (ADR-0065 D1). prefill() given an array carries the values on the node itself, so the form opens filled the instant it appears.'),
                    Action::make('Edit the saved draft')
                        ->action(route('oriel-actions.notify', absolute: false))
                        ->modalHeading('Saved draft')
                        ->prefill(['title' => 'Quarterly report', 'summary' => 'Numbers are up.'])
                        ->schema([
                            TextInput::make('title')->label('Title'),
                            TextInput::make('summary')->label('Summary'),
                        ]),
                ]),
            Section::make('Multi-step modals and chains')
                ->schema([
                    Text::make('A multi-step modal (ADR-0041): Action::steps() puts a wizard in the modal body, so three gated steps need one route and one FormRequest. Each Next validates only its own step.'),
                    Action::make('Start the setup')
                        ->action(route('oriel-actions.setup', absolute: false))
                        ->modalHeading('Set up a project')
                        ->modalWidth(Width::Large)
                        ->steps([
                            Step::make('Project')
                                ->description('Name it and say who to reply to.')
                                ->columns(2)
                                ->schema([
                                    TextInput::make('project')->label('Project name')->placeholder('Artemis')->required(),
                                    TextInput::make('contact_email')->label('Contact email')->placeholder('contact@example.com')->required(),
                                ]),
                            Step::make('People')
                                ->columns(1)
                                ->schema([
                                    TagsInput::make('invites')->label('Invite by email'),
                                ]),
                            Step::make('Review')
                                ->columns(2)
                                ->schema([
                                    TextInput::make('owner_email')->label('Owner email')->placeholder('owner@example.com')->required(),
                                    Checkbox::make('confirm')->label('These details are right'),
                                ]),
                        ]),
                    Text::make('The effects chain stays as the escape hatch a wizard cannot express: its second step is COMPUTED from what the first submitted, so the chain decides its own shape per run.'),
                    Action::make('Start a chain that picks its own second step')
                        ->action(route('oriel-actions.chain.start', absolute: false)),
                    // cancelParentActions() on the trigger that opens the chain: a successful submit closes
                    // its modal and everything it was opened from. Sugar over Effect::closeAllModals,
                    // expressed on the action.
                    Action::make('Start a chain that closes out at the end')
                        ->action(route('oriel-actions.chain.start', absolute: false))
                        ->color('gray')
                        ->cancelParentActions()
                        ->modalHeading('Step one')
                        ->schema([
                            TextInput::make('name')->label('Name'),
                        ]),
                ]),
        ];
    }

    /**
     * Toaster placement, driven per visit so both axes are reachable from a browser test and a
     * visual pass. v5 sets this once in a service provider; Oriel has no core surface for the
     * toaster, so it is the host's prop, and this page is the one place that overrides the host
     * default.
     *
     * Unknown values are dropped: the renderer's prop is a closed union, and a query string is a
     * reader's claim.
     *
     * @return array<string, mixed>
     */
    protected function extraProps(): array
    {
        $alignment = $this->request()->query('alignment');
        $verticalAlignment = $this->request()->query('verticalAlignment');

        $placement = array_filter([
            'alignment' => in_array($alignment, ['start', 'left', 'center', 'end', 'right'], true) ? $alignment : null,
            'verticalAlignment' => in_array($verticalAlignment, ['start', 'center', 'end'], true) ? $verticalAlignment : null,
        ], static fn (?string $value): bool => $value !== null);

        return $placement === [] ? [] : ['toasterPlacement' => $placement];
    }
}
