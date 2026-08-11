<?php

namespace App\Pages;

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\Checkbox;
use Oriel\Oriel\Schema\Components\Fields\ColorPicker;
use Oriel\Oriel\Schema\Components\Fields\DateTimePicker;
use Oriel\Oriel\Schema\Components\Fields\Hidden;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\Textarea;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\TimePicker;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;

class OrielFormPage extends Page
{
    protected static ?string $title = 'Oriel Form';

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Section::make('Contact us')
                ->schema([
                    Form::make(route('oriel-form.store', absolute: false))
                        ->submitLabel('Send message')
                        ->resetOnSuccess()
                        ->schema([
                            TextInput::make('name')
                                ->label('Your name')
                                ->placeholder('Ada Lovelace')
                                ->maxLength(80)
                                ->required(),
                            TextInput::make('email')
                                ->label('Email address')
                                ->placeholder('ada@example.com')
                                ->helperText('We will only use this to reply.')
                                // ADR-0060: the affixes ride the shared concern,
                                // so the same six setters work on the select and
                                // the pickers below without a second emitter.
                                ->prefixIcon('mail')
                                ->inputType('email')
                                ->inputMode('email')
                                ->maxLength(120)
                                ->required()
                                ->live(onBlur: true),
                            // The affix pair a currency field is the archetype
                            // for, and the one place a suffix carries meaning
                            // rather than decoration.
                            TextInput::make('budget')
                                ->label('Budget')
                                ->prefix('$')
                                ->suffix('USD')
                                ->inputType('number')
                                ->inputMode('decimal')
                                ->step('0.01'),
                            Select::make('topic')
                                ->label('Topic')
                                ->placeholder('What is this about?')
                                // ADR-0017 D2 demo: config is read at serialization
                                // through this closure, not at construction.
                                ->options(fn () => config('playground.contact_topics'))
                                ->required()
                                ->live(onBlur: true),
                            Textarea::make('message')
                                ->label('Message')
                                ->placeholder('How can we help?')
                                // ADR-0060: rows() is the STARTING height under
                                // autosize, which is v5's meaning for it too.
                                ->rows(3)
                                ->autosize()
                                ->maxLength(500)
                                ->required(),
                            Toggle::make('subscribe')
                                ->label('Keep me posted about product news')
                                // ADR-0060. The same four setters work on a
                                // ToggleColumn, because they are one concern.
                                ->onIcon('check')
                                ->offIcon('circle-x')
                                ->onColor('success'),
                            // inline(false) stacks the label above the box,
                            // which is what a label this long needs. The
                            // default (beside) is what every other checkbox
                            // in this workspace still renders.
                            Checkbox::make('terms')
                                ->label('I have read the terms of service and accept every one of them')
                                ->inline(false),
                            // The ADR-0049 D4 leaf fields, round-tripping through
                            // a real form beside the fields that shipped before
                            // them. All four are native controls by default; the
                            // pickers accept native(false) for the vendored one.
                            DateTimePicker::make('call_at')
                                ->label('Best time to call')
                                ->seconds(false)
                                ->minutesStep(15),
                            TimePicker::make('reminder_at')
                                ->label('Daily reminder')
                                ->seconds(false),
                            ColorPicker::make('brand_colour')
                                ->label('Your brand colour')
                                ->default('#2563eb'),
                            // A Hidden carries a value the reader never sees,
                            // which is the whole of what it does. It refuses
                            // label() and helperText() rather than accepting them
                            // and never drawing them.
                            Hidden::make('source')->default('playground-form'),
                            // ADR-0035 Part B: the async options fetch is the
                            // non-visit call a rate limiter realistically
                            // catches, because it fires per keystroke. These two
                            // demonstrate what it does about an expired session
                            // and about a throttle: it says which one happened
                            // and stays usable either way, and on a throttle it
                            // waits out Retry-After instead of hammering a
                            // window that is already shut.
                            Select::make('expired_options')
                                ->label('Options behind an expired session')
                                ->placeholder('Type to search')
                                ->optionsUrl(fn (): string => route('oriel-actions.failing', ['status' => 401], absolute: false)),
                            Select::make('throttled_options')
                                ->label('Options behind a throttle')
                                ->placeholder('Type to search')
                                ->optionsUrl(fn (): string => route('oriel-actions.failing', ['status' => 429], absolute: false)),
                        ]),
                ]),
        ];
    }
}
