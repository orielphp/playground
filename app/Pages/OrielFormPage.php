<?php

namespace App\Pages;

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\Textarea;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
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
                                ->required(),
                            TextInput::make('email')
                                ->label('Email address')
                                ->placeholder('ada@example.com')
                                ->helperText('We will only use this to reply.')
                                ->required()
                                ->live(onBlur: true),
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
                                ->rows(6)
                                ->required(),
                            Toggle::make('subscribe')
                                ->label('Keep me posted about product news'),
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
