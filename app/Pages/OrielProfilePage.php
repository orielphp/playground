<?php

namespace App\Pages;

use App\Schema\AddressField;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\KeyValue;
use Oriel\Oriel\Schema\Components\Fields\Radio;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TagsInput;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\ToggleButtons;
use Oriel\Oriel\Schema\Components\Flex;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Tabs;
use Oriel\Oriel\Schema\Components\Tabs\Tab;
use Oriel\Oriel\Schema\Components\Text;

class OrielProfilePage extends Page
{
    protected static ?string $title = 'Oriel Profile';

    /**
     * The layout flagship: the ADR-0027 fields grouped under Tabs (ADR-0032
     * T1), each panel laying its own fields out on the ADR-0028 grid.
     *
     * The tabs matter for more than presentation here. `skills` is validated
     * (max 5 items, each at most 30 characters) and lives in the THIRD tab, so
     * a failed submit has to reveal and mark a tab the user is not looking at.
     * That is the ADR-0032 T2 contract, and this page is what the browser suite
     * drives to prove it.
     *
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Section::make('Your profile')
                ->description('Tabs and grids laying out the ADR-0027 fields')
                ->aside([
                    Text::make('Validation lives on the server. A failure in a tab you are not looking at still reveals itself.'),
                ])
                ->schema([
                    Form::make(route('oriel-profile.store', absolute: false))
                        ->submitLabel('Save profile')
                        ->schema([
                            Tabs::make('Profile sections')
                                // The active tab rides the URL, so a link to a
                                // failing tab reproduces the view (ADR-0032 T3).
                                ->persistTabInQueryString()
                                // These tabs already sit inside a Section, so the
                                // contained surface would draw a card inside a
                                // card. contained() is for tabs standing alone.
                                ->contained(false)
                                ->tabs([
                                    // The columnOrder demo (ADR-0032 F2): the
                                    // reminder is DECLARED first but ordered
                                    // second, so the visible order differs from
                                    // the declaration order at every width. The
                                    // required field reads first, which is why
                                    // you would reach for order in the first
                                    // place.
                                    Tab::make('Dates')
                                        ->icon('circle-check')
                                        ->schema([
                                            // The polarity counterpart (ADR-0027 D4): native(false)
                                            // elects the vendored calendar, so the native input below
                                            // and the calendar popover here demo both render modes.
                                            // Optional, so it never gates the happy submit.
                                            // No placeholder, deliberately: the popover trigger's
                                            // accessible name comes from the field label, so an
                                            // empty calendar-mode field needs no placeholder to
                                            // stay named (the axe dialog-name contract).
                                            DatePicker::make('reminder')
                                                ->label('Reminder date')
                                                ->native(false)
                                                // Month and year dropdowns in the caption (ADR-0027
                                                // date amendment), so a far-off date is a couple of
                                                // clicks away rather than many prev/next presses.
                                                ->captionLayout('month-and-year')
                                                ->displayFormat('d/m/Y')
                                                ->columnOrder(['default' => 2]),
                                            // ADR-0088's five calendar tuners, on a field of their
                                            // own rather than loaded onto `reminder`. Two of them
                                            // are incompatible with the guard that field carries:
                                            // the ADR-0027 hover test clicks [data-today] and then
                                            // hovers the selected cell, which a focused month puts
                                            // out of view and a close-on-select dismisses. Putting
                                            // them here keeps both demos honest and both tests
                                            // independent. All five sit together so one open panel
                                            // shows four of them at once.
                                            DatePicker::make('deadline')
                                                ->label('Deadline')
                                                ->native(false)
                                                ->closeOnDateSelection()
                                                ->defaultFocusedDate('2026-03-04')
                                                ->disabledDates(['2026-03-05', '2026-03-06'])
                                                ->weekStartsOnSunday()
                                                ->locale('de-DE')
                                                ->columnOrder(['default' => 3]),
                                            DatePicker::make('birthday')
                                                ->label('Birthday')
                                                ->minDate('1900-01-01')
                                                ->maxDate('2025-12-31')
                                                ->required()
                                                ->columnOrder(['default' => 1]),
                                        ]),
                                    Tab::make('Preferences')
                                        ->columns(1)
                                        ->schema([
                                            // ADR-0079: the APPLICATION'S OWN
                                            // field, sitting in a core form
                                            // beside core fields and treated by
                                            // every walk as one of them. It is
                                            // the object-valued leaf -- one
                                            // name, a structured value -- and
                                            // the FormRequest keys rules on
                                            // both that name and its parts, so
                                            // the page proves the whole
                                            // ADR-0027 D2 error contract
                                            // reaches a field Oriel does not
                                            // ship.
                                            AddressField::make('address')
                                                ->label('Postal address')
                                                ->helperText('An application-owned field type. Oriel ships no address field.')
                                                ->countries([
                                                    'LK' => 'Sri Lanka',
                                                    'NZ' => 'New Zealand',
                                                    'AU' => 'Australia',
                                                    'GB' => 'United Kingdom',
                                                ])
                                                // A COMPLETE address, and the
                                                // completeness is the point
                                                // rather than the content: a
                                                // one-part seed is invalid
                                                // under this page's own
                                                // PostalAddress rule, so the
                                                // page would have opened in a
                                                // state that fails the moment
                                                // a reader saves anything at
                                                // all, blaming a field they
                                                // never touched. Seeding four
                                                // parts also proves more of
                                                // the resolver than one does.
                                                ->default([
                                                    'street' => '221 Galle Road',
                                                    'city' => 'Colombo',
                                                    'postcode' => '00300',
                                                    'country' => 'LK',
                                                ])
                                                ->columnSpanFull(),
                                            // The Flex row (ADR-0032 F1): two
                                            // panels side by side from md up,
                                            // stacked below it, with the
                                            // narrower one opted out of growing
                                            // so the radio group takes the
                                            // slack.
                                            Flex::make([
                                                Radio::make('contact_preference')
                                                    ->label('Preferred contact')
                                                    ->options(['email' => 'Email', 'phone' => 'Phone', 'none' => 'Do not contact'])
                                                    ->descriptions([
                                                        'none' => 'We will keep your profile but never reach out.',
                                                    ])
                                                    ->default('email'),
                                                // ADR-0060's mutation seam. Enough options
                                                // that a search really narrows the list, so
                                                // select-all under a filter is observably
                                                // different from select-all over everything
                                                // -- which is the whole behaviour, and the
                                                // difference only shows in what is SUBMITTED.
                                                CheckboxList::make('interests')
                                                    ->label('Interests')
                                                    ->options([
                                                        'news' => 'Product news',
                                                        'offers' => 'Offers',
                                                        'research' => 'Research invites',
                                                        'events' => 'Product events',
                                                        'beta' => 'Beta programme',
                                                    ])
                                                    ->searchable()
                                                    ->bulkToggleable()
                                                    ->grow(false),
                                            ])->from('md'),
                                            // ADR-0091. Both shapes on one
                                            // surface, because the difference
                                            // is announced rather than drawn:
                                            // the single control is a
                                            // radiogroup over real radios and
                                            // the multiple one is a plain group
                                            // over real checkboxes, which is
                                            // v5's own split and the reason
                                            // this is not built on a toggle
                                            // group. The colour is what
                                            // SELECTION looks like, so only the
                                            // chosen button carries one.
                                            ToggleButtons::make('visibility')
                                                ->label('Profile visibility')
                                                ->helperText('One joined bar, and the tooltip explains the option it disables.')
                                                ->options([
                                                    'private' => 'Private',
                                                    'team' => 'Team only',
                                                    'public' => 'Public',
                                                ])
                                                ->colors(['team' => 'warning', 'public' => 'success'])
                                                ->icons(['public' => 'circle-check'])
                                                ->tooltips(['public' => 'A public profile is indexed by search engines.'])
                                                ->grouped()
                                                ->default('team'),
                                            ToggleButtons::make('digest_days')
                                                ->label('Send the digest on')
                                                ->helperText('multiple() over the same vocabulary: a group of checkboxes rather than a radio group.')
                                                ->options([
                                                    'mon' => 'Mon',
                                                    'wed' => 'Wed',
                                                    'fri' => 'Fri',
                                                ])
                                                ->multiple()
                                                ->inline()
                                                ->default(['mon', 'fri']),
                                        ]),
                                    // The T2 target: skills is validated and
                                    // lives here, in a tab that is not the
                                    // default, so a failed submit must reveal
                                    // and mark this tab.
                                    Tab::make('Expertise')
                                        ->schema([
                                            TagsInput::make('skills')
                                                ->label('Skills')
                                                ->placeholder('Add a skill and press Enter')
                                                // Enough candidates to overflow the listbox, so the
                                                // browser suite can prove it scrolls past ~8 rather
                                                // than growing the form (ADR-0027 listbox amendment).
                                                ->suggestions([
                                                    'PHP', 'Vue', 'Laravel', 'TypeScript', 'JavaScript', 'Python', 'Go',
                                                    'Rust', 'Ruby', 'Java', 'Kotlin', 'Swift', 'React', 'Tailwind CSS',
                                                ])
                                                // A live compound field (ADR-0027 D2): Precognition
                                                // validates the whole skills array on each change.
                                                ->live(onBlur: true)
                                                ->columnSpanFull(),
                                            // ADR-0089: the five tags members on a
                                            // field of their own, beside the plain
                                            // `skills` above so a browser run can
                                            // compare a tuned chip against an
                                            // untuned one on the same page.
                                            TagsInput::make('labels')
                                                ->label('Labels')
                                                ->placeholder('Add a label')
                                                ->default(['urgent', 'backend'])
                                                ->splitKeys([',', ' '])
                                                ->tagPrefix('#')
                                                ->color('success')
                                                ->reorderable()
                                                ->columnSpanFull(),
                                            KeyValue::make('metadata')
                                                ->label('Metadata')
                                                ->keyLabel('Property')
                                                ->valueLabel('Detail')
                                                ->reorderable()
                                                ->columnSpanFull(),
                                            // ADR-0060: the locked shape. The keys
                                            // belong to the application, so the
                                            // reader edits values and nothing
                                            // else. A locked key is readonly
                                            // rather than disabled, so it keeps
                                            // its place in the tab order.
                                            // ADR-0063. The header-less item, which
                                            // needs a repeater declaring none of
                                            // the controls the header is the only
                                            // place to draw: core REFUSES
                                            // itemHeaders(false) beside
                                            // reorderable(), collapsible() or
                                            // cloneable(), where v5 accepts the
                                            // combination and leaves those
                                            // controls undrawable. A fixed-length
                                            // list is the coherent use: minItems
                                            // equals maxItems, so there is nothing
                                            // to add and nothing to remove, and
                                            // the removal control the header would
                                            // have carried is not missed.
                                            Repeater::make('references')
                                                ->label('References')
                                                ->helperText('Exactly two, so these rows need no chrome of their own.')
                                                ->itemHeaders(false)
                                                ->minItems(2)
                                                ->maxItems(2)
                                                ->defaultItems(2)
                                                ->schema([
                                                    TextInput::make('name')
                                                        ->label('Name')
                                                        ->placeholder('Grace Hopper'),
                                                    TextInput::make('email')
                                                        ->label('Email')
                                                        ->placeholder('grace@example.com'),
                                                ])
                                                ->columnSpanFull(),
                                            KeyValue::make('limits')
                                                ->label('Limits')
                                                ->keyLabel('Setting')
                                                ->valueLabel('Value')
                                                ->default(['seats' => '5', 'projects' => '20'])
                                                ->editableKeys(false)
                                                ->addable(false)
                                                ->deletable(false)
                                                ->columnSpanFull(),
                                        ]),
                                ]),
                        ]),
                ]),
        ];
    }
}
