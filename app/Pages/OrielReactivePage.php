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
 * A REPEATER, whose per-row conditional field is DEFERRED and deliberately not
 * demonstrated here. The server half works and is unit-pinned in core (a row's own
 * `$get('kind')` resolves against that row and the expanded item serializes
 * correctly), but the renderer describes every row from the ONE blank template
 * (`describeForRow`), which is what lets it add a row with no round trip, and a
 * template cannot describe two row shapes at once. Shipping the control here would
 * ship a field that never appears. See the ADR-0048 deferral.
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

                            // Present so the demo covers a reactive form that also
                            // holds a collection field, which is what proves the two
                            // do not interfere. The per-row CONDITION is deferred;
                            // see the class docblock.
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
                                        ->options(['hours' => 'Hours', 'fixed' => 'Fixed price']),
                                    TextInput::make('rate')
                                        ->label('Rate')
                                        ->placeholder('150'),
                                ]),
                        ]),
                ]),
        ];
    }
}
