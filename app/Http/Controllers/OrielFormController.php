<?php

namespace App\Http\Controllers;

use App\Http\Requests\ContactFormRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Components\Card;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\Textarea;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Envelope;

class OrielFormController extends Controller
{
    public function show(Request $request): Response
    {
        $envelope = Envelope::make(
            Stack::make()
                ->gap(6)
                ->schema([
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
                ]),
        );

        return Inertia::render('OrielForm', [
            'envelope' => $envelope,
        ]);
    }

    public function store(ContactFormRequest $request): RedirectResponse
    {
        // Validation runs on resolution of the FormRequest. A precognitive
        // request never reaches here (the dispatcher aborts after
        // validation), so this only executes on a real, valid submit.
        $request->validated();

        Notification::make()
            ->title('Message sent')
            ->body('Thanks! We will reply within a day.')
            ->success()
            ->send();

        return back();
    }
}
