<?php

namespace App\Pages;

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Fields\Checkbox;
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

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            // ADR-0082: sticky(), on the composition that replaced v5's
            // Actions node rather than on a node of its own. This page is long
            // enough that the row is out of view for most of it, which is the
            // case the member exists for and the only one it can be seen in.
            //
            // The mechanism is `position: sticky` rather than v5's fixed bar
            // plus two observers: the browser already does what those are
            // written to reproduce.
            Flex::make([
                // A label of its own rather than a copy of the one below: the
                // page pins several actions BY NAME, and a second button
                // answering to the same name makes every one of those
                // selectors ambiguous. Found by the browser suite, which
                // reported it as a strict-mode violation rather than as a
                // duplicate.
                Action::make('Notify from anywhere')
                    ->action(route('oriel-actions.notify', absolute: false)),
            ])
                ->align('end')
                ->sticky(),

            Section::make('Actions')
                ->schema([
                    Text::make('Trigger a server action. Each button posts to a route that flashes a notification and redirects back.'),
                    Action::make('Send test notification')
                        ->action(route('oriel-actions.notify', absolute: false)),
                    // ADR-0082's trigger chrome, all three on one control so a
                    // reader can see them compose. outlined() keeps the colour
                    // (v5's outlined button does too, and this design system's
                    // own outline variant is colour-neutral, so the colour is
                    // reapplied as a foreground rather than lost). The shortcut
                    // fires the SAME click handler the button does, so there is
                    // one dispatch path rather than two that could drift.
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
                        // ADR-0017 D3 demo: a page-level visible() closure, read at
                        // serialization, omits this action's entire node when false.
                        ->visible(fn () => config('playground.enable_reset_demo_data')),
                    Text::make('The same actions collect behind one trigger off a table, proving a group is not tied to a row.'),
                    ActionGroup::make([
                        Action::make('Send test notification')
                            ->action(route('oriel-actions.notify', absolute: false)),
                        ActionGroup::make([
                            Action::make('Reset demo data')
                                ->action(route('oriel-actions.reset', absolute: false))
                                ->color('danger')
                                ->requiresConfirmation()
                                ->modalHeading('Reset demo data?')
                                ->modalDescription('This permanently clears the demo records and cannot be undone.')
                                ->modalSubmitActionLabel('Reset')
                                ->modalCancelActionLabel('Keep data'),
                        ])->label('Danger zone'),
                    ])->label('More actions'),
                ]),
            // ADR-0035 N6: the notification breadth, demonstrated where the
            // existing notification demos already live.
            Section::make('Notifications')
                ->description('The ADR-0035 breadth: actions in a toast, a persistent toast, an icon, and a predictable id')
                ->schema([
                    Text::make('A toast can carry up to two actions, and they are real Action nodes: the confirming one below opens the same hoisted dialog a row action does, and firing either dismisses its toast so the handler\'s own notification stands alone.'),
                    // ADR-0082's outlined() lands HERE rather than on the
                    // success action beside it, and the reason is a rule this
                    // session applied twice: do not destroy a shipped pin to
                    // demonstrate a new flag. Two tests measure that action by
                    // its SOLID success surface, which is exactly what an
                    // outline removes.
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
            // ADR-0035 Part B: what a non-visit call does when it fails. The
            // prefill fetch is the one demonstrable here; the options fetch has
            // its own pair on the form page, where a Select can host it.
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
            // ADR-0040 M1, M2, M3: the modal breadth, all of it composed from
            // nodes and flags rather than from any new modal machinery.
            Section::make('Modal breadth')
                ->description('A slide-over, an arbitrary body, extra footer actions, and the two dismissal opt-outs')
                ->schema([
                    Text::make('Every control here rides the one modal prop and the existing dialog lifecycle. The slide-over swaps the vendored dialog for the vendored sheet, which wraps the same primitive, so the focus trap and the close transition are shared rather than reimplemented.'),
                    // M1: the same form modal, drawn as an edge panel.
                    Action::make('Open a slide-over')
                        ->action(route('oriel-actions.notify', absolute: false))
                        ->slideOver()
                        ->modalHeading('Edit in a slide-over')
                        ->modalDescription('The same modal contract, anchored to the edge instead of centred.')
                        ->schema([
                            TextInput::make('name')->label('Name'),
                        ]),
                    // M2: arbitrary schema above and below the form, which is
                    // v5's own order. A body of ordinary nodes is what replaces
                    // v5's Blade view here; there is no escape hatch and no
                    // v-html anywhere in the path.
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
                    // M2 again, with no form at all: content alone is a legal
                    // read-only modal, which is how "view a record in a modal"
                    // is expressed.
                    Action::make('Open a read-only modal')
                        ->color('gray')
                        ->modalHeading('About this demo')
                        ->modalContent([
                            Text::make('This modal declares no schema and no action, so it submits nothing. It is content and a close control, which is what makes an Infolist in a modal expressible.'),
                        ]),
                    // M3 plus the two M1 dismissal opt-outs on one action: the
                    // footer carries a second button beside submit, and the
                    // dialog refuses both a backdrop click and Escape.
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
                    // ADR-0082's chrome tail, on one modal so the members can be
                    // read against each other. The heading and the footer are
                    // pinned, which needs a body long enough to scroll, so this
                    // one declares eight fields rather than the usual one.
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
                    // The 2026-09-18 decision sitting: a modal that leaves the
                    // page behind it usable. The point of the demo is what it
                    // does NOT draw — no backdrop, no scroll lock, no focus
                    // trap — so the reader can scroll and click this page while
                    // it is open, which is also what the browser test asserts.
                    Action::make('Open a modal you can click through')
                        ->color('gray')
                        ->modalHeading('Reference')
                        ->modalClickThrough()
                        ->modalSubmitAction(false)
                        ->modalContent([
                            Text::make('This one leaves the page alone. Scroll it, click it, and come back. Escape still closes.'),
                        ]),
                    // ADR-0085. Three of the bag's five landing points on one
                    // action: the trigger, the modal's card and the backdrop
                    // behind it. They are three separate bags because they are
                    // three separate elements, and the demo asserts they do not
                    // cross — a window key must not appear on the overlay.
                    //
                    // The keys here are `data-` hooks, which is what an author
                    // reaches for this channel to write. The channel is RAW
                    // (ADR-0083 D1) and would carry an `onclick` just as
                    // happily; that is the trust it asks for, and
                    // docs/22-extra-attributes.md states the one pattern that
                    // abuses it (a key computed from reader-controlled state).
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
            // ADR-0065: the two members that took the effects channel past the
            // modal vocabulary it started with.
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
                    // ADR-0065 D1: literal prefill. The same prefill() verb, given
                    // data instead of a url, so the modal opens on values the
                    // server already knew and fetches nothing. Compare with the
                    // prefilled row action on the users table, which fetches.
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
                                ->schema([
                                    TextInput::make('owner_email')->label('Owner email')->placeholder('owner@example.com')->required(),
                                    Checkbox::make('confirm')->label('These details are right'),
                                ]),
                        ]),
                    Text::make('The effects chain stays as the escape hatch a wizard cannot express: its second step is COMPUTED from what the first submitted, so the chain decides its own shape per run.'),
                    Action::make('Start a chain that picks its own second step')
                        ->action(route('oriel-actions.chain.start', absolute: false)),
                    // ADR-0040 M1: cancelParentActions() on a chained step, so a
                    // successful submit closes that step AND everything it was
                    // opened from, rather than only itself. Sugar over the
                    // shipped Effect::closeAllModals, expressed on the action.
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
     * Toaster placement (ADR-0071), driven per visit so both axes are drivable
     * from a browser test and a visual pass. Filament v5 sets this once in a
     * service provider; Oriel has no core surface for the toaster at all, so
     * it is the host's prop and this page is the playground's one place that
     * overrides the host default.
     *
     * Unknown values are dropped rather than passed through: the renderer's
     * prop is a closed union, and a query string is a reader's claim.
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
