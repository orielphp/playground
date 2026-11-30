<?php

namespace App\Pages;

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Components\Wizard;
use Oriel\Oriel\Schema\Components\Wizard\Step;

/**
 * A wizard step that defers its fields. The Billing step keeps its place in the progress list
 * and sends its card field when the reader arrives at it; Next waits on it until then, and the
 * submit still runs every step's rules, withheld or not.
 */
class OrielWizardDeferralPage extends Page
{
    protected static ?string $title = 'Oriel Wizard Deferral';

    protected static ?string $navigationLabel = 'Wizard deferral';

    protected static ?string $navigationIcon = 'text-cursor-input';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 200;

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Heading::make('A wizard with a deferred step')->level(1),

            Text::make('The Billing step loads when you reach it. Next on it waits for its fields, then checks them.'),

            self::orderForm(),
        ];
    }

    /** Shared with the request that validates the steps, so the rules come from this schema. */
    public static function orderForm(): Form
    {
        return Form::make(route('oriel-wizard-deferral.store', absolute: false))
            ->submitLabel('Place order')
            ->schema([
                Wizard::make()
                    ->label('Place an order')
                    ->steps([
                        Step::make('Account')
                            ->description('Who is ordering.')
                            ->schema([TextInput::make('email')->label('Email address')->placeholder('ada@example.com')->email()->required()]),
                        Step::make('Billing')
                            ->description('Loaded when you reach it.')
                            ->deferLoading()
                            ->columns(2)
                            ->schema([
                                TextInput::make('card')->label('Card number')->placeholder('4242424242424242')->required()->rules(['digits:16']),
                                TextInput::make('vat')->label('VAT number'),
                            ]),
                        Step::make('Confirm')
                            ->description('Anything we should know.')
                            ->schema([TextInput::make('note')->label('Note')->maxLength(80)]),
                    ]),
            ]);
    }
}
