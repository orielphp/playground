<?php

namespace App\Pages;

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Components\Utilities\Set;

/**
 * ADR-0048: the reactive form demo.
 *
 * Three shapes, each proving something a unit test cannot.
 *
 * THE CANONICAL SHAPE. A `type` select reveals the fields that belong to the
 * branch it names, and hides the other branch's. Both branches are present in the
 * schema and exactly one is on the wire at a time, which is what makes the demo a
 * positive control for itself rather than a field that might merely be broken.
 *
 * A REPEATER whose per-row conditional field is the point (ADR-0053 D4, closing the
 * ADR-0048 deferral): choosing "Hours" on one line reveals that line's `hours` field
 * and leaves its siblings alone, because the condition reads the row's own state.
 * The reveal arrives on that row's first reactive round trip, which is also why a
 * freshly added row shows the short shape until it has had one.
 *
 * AN afterStateUpdated WITH $set, which is the half no client-evaluable condition
 * object could express: choosing a country writes the currency, server side, from
 * a map the client never sees.
 */
class OrielReactivePage extends Page
{
    protected static ?string $title = 'Oriel Reactive';

    /**
     * The map the $set hook reads. It lives server side deliberately: the point of
     * the demo is that arbitrary server logic reaches the client without the client
     * knowing the rule, which is what separates mechanism A from a serialized
     * condition.
     */
    private const array CURRENCIES = [
        'gb' => 'GBP',
        'fr' => 'EUR',
        'us' => 'USD',
    ];

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Section::make('Billing account')
                ->description('The fields below appear and disappear as you choose. Each answer is computed on the server, so the rule that decides it never travels to the browser.')
                ->schema([
                    Form::make(route('oriel-reactive.store', absolute: false))
                        ->submitLabel('Save account')
                        ->schema([
                            Select::make('type')
                                ->label('Account type')
                                ->placeholder('Choose a type')
                                ->options([
                                    'individual' => 'Individual',
                                    'company' => 'Company',
                                ])
                                ->required()
                                ->live(),

                            // The company branch.
                            TextInput::make('company_name')
                                ->label('Company name')
                                ->placeholder('Ada Computing Ltd')
                                ->required()
                                ->visible(fn (Get $get): bool => $get('type') === 'company'),
                            TextInput::make('vat_number')
                                ->label('VAT number')
                                ->placeholder('GB123456789')
                                ->visible(fn (Get $get): bool => $get('type') === 'company'),

                            // The individual branch. Present in the schema at all
                            // times and on the wire only for its own answer, which
                            // is what makes each side the other's positive control.
                            TextInput::make('full_name')
                                ->label('Full name')
                                ->placeholder('Ada Lovelace')
                                ->required()
                                ->visible(fn (Get $get): bool => $get('type') === 'individual'),

                            // disabled() re-evaluation, the row the roadmap called
                            // a silent duplicate of the reactive gap. A company
                            // account may not be billed monthly.
                            Select::make('billing_period')
                                ->label('Billing period')
                                ->placeholder('Choose a period')
                                ->options(['monthly' => 'Monthly', 'annual' => 'Annual'])
                                // The helper is reactive too, because a fixed one
                                // read "A company account is billed annually" on the
                                // individual branch, where it explains a restriction
                                // that is not in force. Found in the visual pass.
                                ->helperText(fn (Get $get): string => $get('type') === 'company'
                                    ? 'A company account is billed annually.'
                                    : 'Individual accounts may be billed either way.')
                                ->disabled(fn (Get $get): bool => $get('type') === 'company'),

                            // afterStateUpdated with $set: the currency is decided
                            // server side and arrives as a value, not a rule.
                            Select::make('country')
                                ->label('Country')
                                ->placeholder('Choose a country')
                                ->options(['gb' => 'United Kingdom', 'fr' => 'France', 'us' => 'United States'])
                                ->live()
                                ->afterStateUpdated(function (Set $set, mixed $state): void {
                                    $set('currency', self::CURRENCIES[is_string($state) ? $state : ''] ?? '');
                                }),
                            TextInput::make('currency')
                                ->label('Currency')
                                ->helperText('Filled in for you when you choose a country.')
                                ->disabled(),

                            // The per-row conditional (ADR-0053 D4). `$get('kind')`
                            // resolves RELATIVE to the row the closure is evaluated
                            // in (ADR-0048 D4), which is the only spelling an author
                            // can write inside an item: the row index is not knowable
                            // when the schema is authored.
                            Repeater::make('lines')
                                ->label('Order lines')
                                ->addActionLabel('Add a line')
                                ->schema([
                                    TextInput::make('description')
                                        ->label('Description')
                                        ->placeholder('Consulting'),
                                    Select::make('kind')
                                        ->label('Charged by')
                                        ->placeholder('Choose')
                                        ->options(['hours' => 'Hours', 'fixed' => 'Fixed price'])
                                        ->live(),
                                    TextInput::make('hours')
                                        ->label('Hours')
                                        ->placeholder('8')
                                        ->visible(fn (Get $get): bool => $get('kind') === 'hours'),
                                    TextInput::make('rate')
                                        ->label('Rate')
                                        ->placeholder('150'),
                                ]),
                        ]),
                ]),

            // ADR-0065 D4: the SAVED order, which is the shape that found the
            // first-render seed gap.
            //
            // Everything above starts empty, and that is exactly why nothing here
            // ever exercised a prefilled first render: a blank row has chosen
            // nothing, so a per-row condition resolving to false looks correct. A
            // form filled from a record is the case where it is not. The first line
            // below charges by the hour and its Hours field belongs on screen the
            // moment the page paints, with no round trip; the second charges a fixed
            // price and is the positive control that the first is a resolved
            // condition rather than a field that simply always renders.
            Section::make('A saved order')
                ->description('This form opens on values it was filled with, the way an edit screen does. Each line already shows the right shape on the first paint, before anything has been sent to the server.')
                ->schema([
                    Form::make(route('oriel-reactive.store', absolute: false))
                        ->submitLabel('Save order')
                        ->schema([
                            TextInput::make('reference')
                                ->label('Reference')
                                ->placeholder('ORD-1024'),

                            Repeater::make('saved_lines')
                                ->label('Saved lines')
                                ->addActionLabel('Add a saved line')
                                ->schema([
                                    TextInput::make('description')
                                        ->label('Description')
                                        ->placeholder('Consulting'),
                                    Select::make('kind')
                                        ->label('Charged by')
                                        ->placeholder('Choose')
                                        ->options(['hours' => 'Hours', 'fixed' => 'Fixed price'])
                                        ->live(),
                                    TextInput::make('worked_hours')
                                        ->label('Worked hours')
                                        ->placeholder('8')
                                        ->visible(fn (Get $get): bool => $get('kind') === 'hours'),
                                ]),
                        ])
                        ->fill([
                            'reference' => 'ORD-1024',
                            'saved_lines' => [
                                ['description' => 'Advisory retainer', 'kind' => 'hours'],
                                ['description' => 'Fixed audit', 'kind' => 'fixed'],
                            ],
                        ]),
                ]),
        ];
    }
}
