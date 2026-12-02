<?php

namespace App\Pages;

use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\MorphToSelect;
use Oriel\Oriel\Schema\Components\Fields\MorphToSelect\Type as MorphToSelectType;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\Textarea;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Components\Utilities\Set;

/**
 * The reactive form demo, three shapes a unit test cannot prove.
 *
 * The canonical shape: a `type` select reveals its branch's fields and hides the other's. Both are
 * in the schema and one is on the wire, so each is the other's positive control.
 *
 * A repeater with a per-row conditional: choosing "Hours" on one line reveals that line's `hours`
 * field alone, because the condition reads the row's own state. The reveal arrives on that row's
 * first round trip, so a fresh row shows the short shape until then.
 *
 * An afterStateUpdated with $set: choosing a country writes the currency server side from a map
 * the client never sees.
 *
 * The fields' own `required()`, `maxLength()`, `maxItems()` and `rules()` are the rules
 * `ReactiveAccountRequest` validates against, with hidden ones scoped out per row.
 */
class OrielReactivePage extends Page
{
    protected static ?string $title = 'Oriel Reactive';

    protected static ?string $navigationLabel = 'Reactive';

    protected static ?string $navigationIcon = 'zap';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 200;

    /**
     * The map the $set hook reads, server side on purpose: arbitrary server logic reaches the
     * client without the client knowing the rule, which a serialized condition could not do.
     */
    private const array CURRENCIES = [
        'gb' => 'GBP',
        'fr' => 'EUR',
        'us' => 'USD',
    ];

    /** What the estimate modal's $set hook reads, server side like the currency map. */
    private const array ARRIVALS = [
        'standard' => '5 working days',
        'express' => '1 working day',
        'pickup' => 'Ready in 2 hours',
    ];

    /**
     * A modal whose fields answer each other through the page's re-evaluation endpoint: the method
     * reveals its field, and a hook writes the arrival estimate from a server-side map. It opens
     * click-through, so the billing form behind it stays usable, which proves the two round trips
     * keep to themselves.
     */
    public static function estimateAction(): Action
    {
        return Action::make('Estimate delivery')
            ->key('estimate')
            ->color('gray')
            ->modalHeading('Estimate delivery')
            ->modalDescription('Pick a method. The arrival estimate is worked out on the server as you choose.')
            ->modalSubmitActionLabel('Send estimate')
            ->modalClickThrough()
            ->action(route('oriel-reactive.estimate', absolute: false))
            ->schema([
                Select::make('method')
                    ->label('Delivery method')
                    ->options(['standard' => 'Standard', 'express' => 'Express', 'pickup' => 'Pick up in store'])
                    ->default('standard')
                    ->live()
                    ->afterStateUpdated(fn (?string $state, Set $set) => $set('eta', self::ARRIVALS[(string) $state] ?? '')),
                TextInput::make('eta')
                    ->label('Arrives in')
                    ->default(self::ARRIVALS['standard']),
                TextInput::make('fee')
                    ->label('Express fee')
                    ->default('9.50')
                    ->visible(fn (Get $get): bool => $get('method') === 'express'),
                Select::make('store')
                    ->label('Store')
                    ->options(['leeds' => 'Leeds', 'york' => 'York'])
                    ->visible(fn (Get $get): bool => $get('method') === 'pickup'),
            ]);
    }

    /**
     * A row action whose modal re-evaluates. The table serializes one modal for every row, so the
     * page re-evaluates that one schema; the row reaches the submit through its url, which the
     * table filled with the row's key before the modal opened.
     */
    public static function ordersTable(): Table
    {
        return Table::make('orders')
            ->records([
                ['_key' => 'A-1001', 'number' => 'A-1001', 'customer' => 'Ada Lovelace', 'total' => '£48.00'],
                ['_key' => 'A-1002', 'number' => 'A-1002', 'customer' => 'Grace Hopper', 'total' => '£112.50'],
                ['_key' => 'A-1003', 'number' => 'A-1003', 'customer' => 'Katherine Johnson', 'total' => '£19.99'],
            ])
            ->columns([
                TextColumn::make('number')->label('Order'),
                TextColumn::make('customer')->label('Customer'),
                TextColumn::make('total')->label('Total'),
            ])
            ->recordActions([
                Action::make('Refund')
                    ->key('refund')
                    ->color('gray')
                    ->modalHeading('Refund order')
                    ->modalSubmitActionLabel('Request refund')
                    ->action('/oriel-reactive/refund/{key}')
                    // The reason last given for this order, fetched from the
                    // action's own url. A modal that opens holding values it did
                    // not render with re-evaluates once as it opens, so an order
                    // whose last reason was "Something else" opens with its note.
                    ->prefill()
                    ->schema([
                        Select::make('reason')
                            ->label('Reason')
                            ->options(['damaged' => 'Arrived damaged', 'late' => 'Arrived late', 'other' => 'Something else'])
                            ->live(),
                        Textarea::make('note')
                            ->label('Tell us what happened')
                            ->visible(fn (Get $get): bool => $get('reason') === 'other'),
                    ]),
            ]);
    }

    /**
     * The billing account form, one definition for what the reader sees and what the server
     * accepts: `ReactiveAccountRequest` composes the rules the fields declare. `lines.*.hours` is
     * required and hidden on lines not charged by the hour, so its rule is scoped per row from the
     * condition that draws the field, evaluated against the posted values. The request stays the
     * authority over every key it names.
     */
    public static function accountForm(): Form
    {
        return Form::make(route('oriel-reactive.store', absolute: false))
            ->submitLabel('Save account')
            ->schema([
                Select::make('type')
                    ->label('Account type')
                    ->placeholder('Choose a type')
                    ->options([
                        'individual' => 'Individual',
                        'company' => 'Company',
                    ])
                    // This required() is the rule, and the option list below supplies the composed
                    // `in`, so the request writes neither.
                    ->required()
                    ->live(),

                TextInput::make('company_name')
                    ->label('Company name')
                    ->placeholder('Ada Computing Ltd')
                    ->required()
                    // The ceiling and type rule live on the field, so the request need not restate
                    // them.
                    ->maxLength(255)
                    ->rules(['string'])
                    ->visible(fn (Get $get): bool => $get('type') === 'company'),
                TextInput::make('vat_number')
                    ->label('VAT number')
                    ->placeholder('GB123456789')
                    ->maxLength(32)
                    ->visible(fn (Get $get): bool => $get('type') === 'company'),

                // The individual branch. Present in the schema at all
                // times and on the wire only for its own answer, which
                // is what makes each side the other's positive control.
                TextInput::make('full_name')
                    ->label('Full name')
                    ->placeholder('Ada Lovelace')
                    ->required()
                    ->maxLength(255)
                    ->rules(['string'])
                    ->visible(fn (Get $get): bool => $get('type') === 'individual'),

                // disabled() re-evaluates too: a company account may not be billed monthly.
                Select::make('billing_period')
                    ->label('Billing period')
                    ->placeholder('Choose a period')
                    ->options(['monthly' => 'Monthly', 'annual' => 'Annual'])
                    // The helper is reactive too: a fixed one would explain a restriction on the
                    // individual branch, where it is not in force.
                    ->helperText(fn (Get $get): string => $get('type') === 'company'
                        ? 'A company account is billed annually.'
                        : 'Individual accounts may be billed either way.')
                    // A disabled field is excluded, so a company's posted period is
                    // never written; this option list decides only while enabled.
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

                // The per-row conditional. `$get('kind')` resolves relative to the row the closure
                // is evaluated in, the only spelling an author can write inside an item, since the
                // row index is unknown when the schema is authored.
                Repeater::make('lines')
                    ->label('Order lines')
                    ->addActionLabel('Add a line')
                    // maxItems() is where `array|max:6` comes from.
                    ->maxItems(6)
                    ->schema([
                        TextInput::make('description')
                            ->label('Description')
                            ->placeholder('Consulting')
                            ->maxLength(120)
                            ->rules(['string']),
                        Select::make('kind')
                            ->label('Charged by')
                            ->placeholder('Choose')
                            ->options(['hours' => 'Hours', 'fixed' => 'Fixed price'])
                            ->live(),
                        // Required, and absent from any row not charged by the hour, so the rule
                        // is compiled per row against that row's `kind`: row 0 can fail `required`
                        // while row 1 has no such rule.
                        TextInput::make('hours')
                            ->label('Hours')
                            ->placeholder('8')
                            ->required()
                            // A quantity, so a value rule as well as required(),
                            // which is what makes the two failures a row apart
                            // legible: row 0 can fail `required` while row 2 fails
                            // `numeric` and row 1 carries neither rule at all.
                            ->rules(['numeric', 'min:0'])
                            ->visible(fn (Get $get): bool => $get('kind') === 'hours'),
                        TextInput::make('rate')
                            ->label('Rate')
                            ->placeholder('150')
                            ->rules(['numeric', 'min:0']),
                    ]),
            ]);
    }

    /**
     * The body a failed submit was refused with, as Laravel flashed it.
     *
     * @return array<string, mixed>
     */
    private static function refusedInput(): array
    {
        $old = session()->getOldInput();

        return is_array($old) ? $old : [];
    }

    /**
     * The saved order form, with its own route and request so its rules come from its own schema:
     * posting to the account form's route would compose that form's required `type`, which nothing
     * here answers, and every save would 422 with nothing drawn.
     */
    public static function savedOrderForm(): Form
    {
        return Form::make(route('oriel-reactive.order', absolute: false))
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
            ]);
    }

    /**
     * The form whose FormRequest and schema disagree, the state the orphan notice exists for.
     * `OrphanNoticeRequest` composes these fields' rules, so the hidden branch derives `exclude`,
     * then overrides that key with a bare `required`: the 422 comes back keyed to `tax_reference`,
     * which on the Individual branch has no field to land on.
     *
     * Both branches ship as each other's positive control: on Company the message is drawn beside
     * the field; on Individual only the form-level notice stands between the reader and a save
     * button that silently does nothing.
     */
    public static function orphanNoticeForm(): Form
    {
        return Form::make(route('oriel-reactive.orphan', absolute: false))
            ->submitLabel('Save filing')
            ->schema([
                Select::make('filer')
                    ->label('Filing as')
                    ->placeholder('Choose')
                    ->options([
                        'company' => 'Company',
                        'individual' => 'Individual',
                    ])
                    ->required()
                    ->live(),

                TextInput::make('tax_reference')
                    ->label('Tax reference')
                    ->placeholder('1234567890')
                    ->visible(fn (Get $get): bool => $get('filer') === 'company'),
            ]);
    }

    /**
     * The two candidate types carry their own records, embedded on the wire: no options route, and
     * no request to fill the second selector.
     */
    public static function assignableForm(): Form
    {
        return Form::make(route('oriel-reactive.assign', absolute: false))
            ->submitLabel('Save the assignment')
            ->schema([
                MorphToSelect::make('assignable')
                    ->label('Assigned to')
                    // Two candidate types read better as a row of choices than a dropdown, the
                    // case v5 ships this flag for. Only the type half's drawing changes.
                    ->typeSelectToggleButtons()
                    ->types([
                        MorphToSelectType::make(User::class)
                            ->label('Person')
                            ->options(User::query()->where('demo', true)->orderBy('name')->pluck('name', 'id')->all()),
                        MorphToSelectType::make(Team::class)
                            ->label('Team')
                            ->options(Team::query()->orderBy('name')->pluck('name', 'id')->all()),
                    ]),
            ])
            ->fill(self::assignedTask()?->only(['assignable_type', 'assignable_id']) ?? []);
    }

    /**
     * The demo's record, resolved by key so the page and its controller agree on the task.
     * Nullable: `firstOrFail()` would 404 the whole page on the unseeded database the Feature
     * suite uses; only the write needs a target.
     */
    public static function assignedTask(): ?Task
    {
        return Task::query()->orderBy('id')->first();
    }

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Section::make('Billing account')
                ->description('The fields below appear and disappear as you choose. Each answer is computed on the server, so the rule that decides it never travels to the browser.')
                ->schema([
                    // A failed submit redirects here, and a conditional form must come back in the
                    // shape the reader submitted or the messages have no fields to land on.
                    // Laravel flashes the refused body, so seeding from it re-resolves every
                    // condition against the values the rules were scoped by. Empty on an ordinary
                    // visit, where fill() is a no-op.
                    self::accountForm()->fill(self::refusedInput()),
                ]),

            Section::make('Delivery estimate')
                ->description('The modal re-evaluates on the server as you choose, like the form above. It leaves this page usable behind it, so you can keep editing the billing account while it is open.')
                ->schema([self::estimateAction()]),

            Section::make('Recent orders')
                ->description('Each row opens its own refund modal. Choosing "Something else" asks for a note, and the refund goes to the row you opened.')
                ->schema([self::ordersTable()]),

            // The saved order: a form filled from a record, the case a blank form never exercises,
            // since a blank row has chosen nothing and a false condition looks correct. The first
            // line charges by the hour, so its Hours field is on screen at first paint with no
            // round trip; the second charges a fixed price, the positive control that the first is
            // a resolved condition.
            Section::make('A saved order')
                ->description('This form opens on values it was filled with, the way an edit screen does. Each line already shows the right shape on the first paint, before anything has been sent to the server.')
                ->schema([
                    self::savedOrderForm(),
                ]),

            // The polymorphic picker. Nothing client-side knows the second selector depends on the
            // first: the key selector's options are a closure over the type selector's value, so
            // every change is one reactive round trip and the server decides the second list.
            Section::make('Who a task is assigned to')
                ->description('Two selectors over one polymorphic relation. Choosing a kind re-scopes the records below it, and the record selector stays disabled until there is a kind for it to belong to.')
                ->schema([
                    self::assignableForm(),
                ]),

            // The orphan notice. Choose "Individual" and save: the request requires a field the
            // schema hid, so the notice is what the reader gets. "Company" draws the message beside
            // the field, the positive control that the notice is not always on.
            Section::make('When a rule outlives its field')
                ->description('This form\'s request deliberately disagrees with its schema. Saving as an individual is refused for a field that is not on screen, which is the one case a message cannot be drawn beside its own field.')
                ->schema([
                    self::orphanNoticeForm()->fill(self::refusedInput()),
                ]),
        ];
    }
}
