<?php

namespace App\Pages;

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Card;
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\KeyValue;
use Oriel\Oriel\Schema\Components\Fields\Radio;
use Oriel\Oriel\Schema\Components\Fields\TagsInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Heading;

class OrielProfilePage extends Page
{
    protected static ?string $title = 'Oriel Profile';

    /**
     * A second Oriel form page (ADR-0027 D10) exercising all five new fields
     * with realistic semantics, proving Page reuse alongside the contact form.
     *
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Card::make()
                ->header([
                    Heading::make('Your profile')->level(1),
                ])
                ->schema([
                    Form::make(route('oriel-profile.store', absolute: false))
                        ->submitLabel('Save profile')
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
                            DatePicker::make('reminder')
                                ->label('Reminder date')
                                ->placeholder('Pick a date')
                                ->native(false)
                                // Month and year dropdowns in the caption (ADR-0027
                                // date amendment), so a far-off date is a couple of
                                // clicks away rather than many prev/next presses.
                                ->captionLayout('month-and-year')
                                ->displayFormat('d/m/Y'),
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
                                ->live(),
                            KeyValue::make('metadata')
                                ->label('Metadata')
                                ->keyLabel('Property')
                                ->valueLabel('Detail')
                                ->reorderable(),
                        ]),
                ]),
        ];
    }
}
