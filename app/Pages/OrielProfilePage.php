<?php

namespace App\Pages;

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\KeyValue;
use Oriel\Oriel\Schema\Components\Fields\Radio;
use Oriel\Oriel\Schema\Components\Fields\TagsInput;
use Oriel\Oriel\Schema\Components\Fieldset;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Section;

class OrielProfilePage extends Page
{
    protected static ?string $title = 'Oriel Profile';

    /**
     * The ADR-0028 layout flagship: the five ADR-0027 fields relaid on a
     * two-column grid, with sections grouping the halves, a full-width
     * fieldset for the free-form entries, and columnSpanFull() proving the
     * span vocabulary end to end.
     *
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Section::make('Your profile')
                ->description('Grid, sections, and a fieldset laying out the ADR-0027 fields')
                ->schema([
                    Form::make(route('oriel-profile.store', absolute: false))
                        ->submitLabel('Save profile')
                        ->schema([
                            Grid::make()
                                ->schema([
                                    Section::make('Dates')
                                        ->schema([
                                            DatePicker::make('birthday')
                                                ->label('Birthday')
                                                ->minDate('1900-01-01')
                                                ->maxDate('2025-12-31')
                                                ->required(),
                                            // The polarity counterpart (ADR-0027 D4): native(false)
                                            // elects the vendored calendar, so the native input above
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
                                                ->displayFormat('d/m/Y'),
                                        ]),
                                    Section::make('Preferences')
                                        ->schema([
                                            Radio::make('contact_preference')
                                                ->label('Preferred contact')
                                                ->options(['email' => 'Email', 'phone' => 'Phone', 'none' => 'Do not contact'])
                                                ->descriptions([
                                                    'none' => 'We will keep your profile but never reach out.',
                                                ])
                                                ->default('email')
                                                ->inline(),
                                            CheckboxList::make('interests')
                                                ->label('Interests')
                                                ->options(['news' => 'Product news', 'offers' => 'Offers', 'research' => 'Research invites'])
                                                ->columns(2),
                                        ]),
                                    Fieldset::make('Expertise')
                                        ->columnSpanFull()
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
                                                ->live()
                                                ->columnSpanFull(),
                                            KeyValue::make('metadata')
                                                ->label('Metadata')
                                                ->keyLabel('Property')
                                                ->valueLabel('Detail')
                                                ->reorderable()
                                                ->columnSpanFull(),
                                        ]),
                                ]),
                        ]),
                ]),
        ];
    }
}
