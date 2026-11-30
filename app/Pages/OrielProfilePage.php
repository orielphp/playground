<?php

namespace App\Pages;

use App\Schema\AddressField;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\Fields\Builder;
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

    protected static ?string $navigationLabel = 'Profile';

    protected static ?string $navigationIcon = 'circle-user';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 200;

    /**
     * The layout flagship: the profile fields under Tabs, each panel on the grid. `skills` is
     * validated (max 5, each at most 30 characters) and lives in the third tab, so a failed submit
     * must reveal and mark a tab the user is not looking at, which the browser suite drives.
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
                                // The active tab rides the URL, so a link to a failing tab
                                // reproduces the view.
                                ->persistTabInQueryString()
                                // These tabs already sit inside a Section, so the
                                // contained surface would draw a card inside a
                                // card. contained() is for tabs standing alone.
                                ->contained(false)
                                ->tabs([
                                    // columnOrder: the reminder is declared first but ordered
                                    // second, so the visible order differs from the declaration at
                                    // every width and the required field reads first.
                                    Tab::make('Dates')
                                        ->icon('circle-check')
                                        ->columns(2)
                                        ->schema([
                                            // native(false) elects the vendored calendar, so this
                                            // and the native input below demo both modes.
                                            // Optional, so it never gates the happy submit. No
                                            // placeholder: the popover trigger is named by the
                                            // field label.
                                            DatePicker::make('reminder')
                                                ->label('Reminder date')
                                                ->native(false)
                                                // Month and year dropdowns in the caption, so a
                                                // far-off date is a couple of clicks away.
                                                ->captionLayout('month-and-year')
                                                ->displayFormat('d/m/Y')
                                                ->columnOrder(['default' => 2]),
                                            // The five calendar tuners on a field of their own:
                                            // two conflict with `reminder`'s hover test (a focused
                                            // month moves the selected cell out of view, and
                                            // close-on-select dismisses it), so both demos stay
                                            // independent. Together, one open panel shows four of
                                            // them.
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
                                            // The application's own field in a core form, treated
                                            // by every walk as one of them: an object-valued leaf
                                            // whose rules are keyed on its name and its parts, so
                                            // the whole error contract reaches a field Oriel does
                                            // not ship.
                                            AddressField::make('address')
                                                ->label('Postal address')
                                                ->helperText('An application-owned field type. Oriel ships no address field.')
                                                ->countries([
                                                    'LK' => 'Sri Lanka',
                                                    'NZ' => 'New Zealand',
                                                    'AU' => 'Australia',
                                                    'GB' => 'United Kingdom',
                                                ])
                                                // A complete address: a one-part seed would fail
                                                // this page's PostalAddress rule, so the page
                                                // would open failing on a field the reader never
                                                // touched.
                                                ->default([
                                                    'street' => '221 Galle Road',
                                                    'city' => 'Colombo',
                                                    'postcode' => '00300',
                                                    'country' => 'LK',
                                                ])
                                                ->columnSpanFull(),
                                            // Two panels side by side from md up, stacked below,
                                            // with the narrower one not growing so the radio group
                                            // takes the slack.
                                            Flex::make([
                                                Radio::make('contact_preference')
                                                    ->label('Preferred contact')
                                                    ->options(['email' => 'Email', 'phone' => 'Phone', 'none' => 'Do not contact'])
                                                    ->descriptions([
                                                        'none' => 'We will keep your profile but never reach out.',
                                                    ])
                                                    ->default('email')
                                                    ->extraInputAttributes(['data-testid' => 'contact-option', 'data-demo-bag' => 'option']),
                                                // Enough options that a search narrows the list,
                                                // so select-all under a filter differs from
                                                // select-all over everything, which shows only in
                                                // what is submitted.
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
                                                    ->extraInputAttributes(['data-testid' => 'interest-option', 'data-demo-bag' => 'option'])
                                                    ->grow(false),
                                            ])->from('md'),
                                            // Both shapes on one surface: the single control is a
                                            // radiogroup over real radios and the multiple one a
                                            // group over real checkboxes, v5's split and why this
                                            // is not a toggle group. Only the chosen button
                                            // carries the colour, since the colour is what
                                            // selection looks like.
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
                                                ->extraInputAttributes(['data-testid' => 'visibility-option', 'data-demo-bag' => 'option'])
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
                                            // The three layouts under v5's levers. columns(2)
                                            // fills down each column and every button is as wide
                                            // as its word; the long word truncates at its track.
                                            ToggleButtons::make('priority')
                                                ->label('Default priority')
                                                ->helperText('Two columns, filled down each column as in Filament.')
                                                ->options([
                                                    'low' => 'Low',
                                                    'normal' => 'Normal',
                                                    'high' => 'High',
                                                    'urgent' => 'Urgent',
                                                    'someday' => 'Whenever there is a quiet afternoon with nothing else on the list',
                                                ])
                                                ->columns(2)
                                                ->default('normal'),
                                            ToggleButtons::make('density')
                                                ->label('Density')
                                                ->helperText('gridDirection(row) fills across, and fullWidth() stretches each button to its column.')
                                                ->options(['compact' => 'Compact', 'cozy' => 'Cozy', 'comfortable' => 'Comfortable'])
                                                ->columns(2)
                                                ->gridDirection('row')
                                                ->fullWidth()
                                                ->size('lg')
                                                ->default('cozy'),
                                            ToggleButtons::make('week_start')
                                                ->label('Week starts on')
                                                ->options(['saturday' => 'Saturday', 'sunday' => 'Sunday', 'monday' => 'Monday'])
                                                ->grouped()
                                                ->fullWidth()
                                                ->size('xs')
                                                ->default('monday'),
                                            ToggleButtons::make('reminder_cadence')
                                                ->label('Remind me')
                                                ->options(['never' => 'Never', 'daily' => 'Daily', 'weekly' => 'Weekly'])
                                                ->inline()
                                                ->fullWidth()
                                                ->size('xl')
                                                ->default('weekly'),
                                            // searchable(): the picker is a popover holding a
                                            // filter and a listbox, since a menu cannot own a
                                            // text field. The projects form keeps the menu.
                                            Builder::make('page_sections')
                                                ->label('Profile page sections')
                                                ->helperText('Type in the block picker to narrow its six block types.')
                                                ->blocks([
                                                    Block::make('hero')->label('Hero banner')->icon('image')->schema([TextInput::make('headline')->label('Headline')]),
                                                    Block::make('heading')->label('Heading')->icon('heading')->schema([TextInput::make('text')->label('Text')]),
                                                    Block::make('paragraph')->label('Paragraph')->icon('text')->schema([TextInput::make('body')->label('Body')]),
                                                    Block::make('quote')->label('Pull quote')->icon('quote')->maxItems(1)->schema([TextInput::make('quote')->label('Quote')]),
                                                    Block::make('gallery')->label('Image gallery')->schema([TextInput::make('caption')->label('Caption')]),
                                                    Block::make('cta')->label('Call to action')->schema([TextInput::make('link')->label('Link')]),
                                                ])
                                                ->blockPickerColumns(2)
                                                ->addBetweenAction()
                                                ->searchable()
                                                ->searchPrompt('Find a section')
                                                ->columnSpanFull(),
                                        ]),
                                    // The tab-reveal target: skills is validated and lives in a
                                    // non-default tab, so a failed submit must reveal and mark it.
                                    Tab::make('Expertise')
                                        ->schema([
                                            TagsInput::make('skills')
                                                ->label('Skills')
                                                ->placeholder('Add a skill and press Enter')
                                                // Enough candidates to overflow the listbox, so
                                                // the browser suite proves it scrolls past about
                                                // eight rather than growing the form.
                                                ->suggestions([
                                                    'PHP', 'Vue', 'Laravel', 'TypeScript', 'JavaScript', 'Python', 'Go',
                                                    'Rust', 'Ruby', 'Java', 'Kotlin', 'Swift', 'React', 'Tailwind CSS',
                                                ])
                                                // A live compound field: Precognition validates
                                                // the whole skills array on each change.
                                                ->live(onBlur: true)
                                                ->extraInputAttributes(['data-testid' => 'skills-control', 'data-demo-bag' => 'input'])
                                                ->columnSpanFull(),
                                            // The five tags members on their own field, beside the
                                            // plain `skills`, so a browser run compares a tuned
                                            // chip with an untuned one.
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
                                            // The header-less item, on a repeater declaring none
                                            // of the controls only a header can draw: core refuses
                                            // itemHeaders(false) beside reorderable(),
                                            // collapsible() or cloneable(), where v5 accepts it
                                            // and leaves them undrawable. A fixed-length list
                                            // (minItems equals maxItems) is the coherent use.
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
                                            // The locked shape: the keys are the application's, so
                                            // the reader edits values only. A locked key is
                                            // readonly rather than disabled, so it keeps its place
                                            // in the tab order.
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
                        ])
                        ->fill(['page_sections' => [
                            ['type' => 'hero', 'data' => ['headline' => 'Hello']],
                            ['type' => 'quote', 'data' => ['quote' => 'Ship it.']],
                        ]]),
                ]),
        ];
    }
}
