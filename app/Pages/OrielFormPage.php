<?php

namespace App\Pages;

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Card;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\Textarea;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Heading;

class OrielFormPage extends Page
{
    protected static ?string $title = 'Oriel Form';

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Card::make()
                ->header([
                    Heading::make('Contact us')->level(1),
                ])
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
                                ->live(),
                            Select::make('topic')
                                ->label('Topic')
                                ->placeholder('What is this about?')
                                // ADR-0017 D2 demo: config is read at serialization
                                // through this closure, not at construction.
                                ->options(fn () => config('playground.contact_topics'))
                                ->required()
                                ->live(),
                            Textarea::make('message')
                                ->label('Message')
                                ->placeholder('How can we help?')
                                ->rows(6)
                                ->required(),
                            Toggle::make('subscribe')
                                ->label('Keep me posted about product news'),
                        ]),
                ]),
        ];
    }
}
