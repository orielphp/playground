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
 *
 * ADR-0073 added a fourth thing this page proves, and it needs no new widget: the
 * fields' own `required()`, `maxLength()`, `maxItems()` and `rules()` declarations
 * ARE the rules `ReactiveAccountRequest` validates against, with the hidden ones
 * scoped out per row from the posted state.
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
     * ADR-0102: what the estimate modal's $set hook reads, server side for the
     * same reason the currency map above is.
     */
    private const array ARRIVALS = [
        'standard' => '5 working days',
        'express' => '1 working day',
        'pickup' => 'Ready in 2 hours',
    ];

    /**
     * ADR-0102: a modal whose fields answer each other, the page's own
     * re-evaluation endpoint reaching an action. The method reveals the field
     * that belongs to it and a hook writes the arrival estimate from a map the
     * client never sees. It opens click-through, so the billing form above stays
     * usable behind it, which is the case that proves the two round trips keep to
     * themselves: the modal's asks for the modal alone, and the page form's never
     * reaches the modal.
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
                    ->afterStateUpdated(fn (?string $state, Set $set) => $set('eta', self::ARRIVALS[$state] ?? '')),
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
     * ADR-0102: a row action whose modal re-evaluates. The table serializes one
     * modal for every row, so what the page re-evaluates is that one schema; the
     * row reaches the submit through its url, which the table filled with the
     * row's key before the modal opened and which the modal keeps.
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
     * ADR-0073: the billing account form, extracted so ONE definition is both the
     * thing the reader sees and the thing that decides what the server accepts.
     *
     * `ReactiveAccountRequest` composes the rules the fields below declare, which
     * is why `required()`, `maxLength()`, `maxItems()` and `rules()` sit on the
     * fields rather than being written a second time in the request. The case
     * ADR-0073 exists for is `lines.*.hours`: it is REQUIRED and it is hidden on
     * any line that is not charged by the hour, so its rule has to be scoped to
     * the rows that actually show it. The form derives that scoping from the same
     * condition the field is drawn by, evaluated per row against the posted
     * values, and the request stays the authority (ADR-0005) over every key it
     * names itself.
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
                    // ADR-0073: this required() is the rule, and the option list
                    // below it is where the composed `in` rule comes from, so the
                    // request writes neither.
                    ->required()
                    ->live(),

                // The company branch.
                TextInput::make('company_name')
                    ->label('Company name')
                    ->placeholder('Ada Computing Ltd')
                    ->required()
                    // The ceiling and the type rule the request used to carry: a
                    // declaration moved rather than dropped, so nothing the server
                    // used to refuse became acceptable.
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
                    // A DISABLED field is still validated (v5 does the same): only
                    // a hidden one is excluded, so this option list still decides
                    // what the server accepts here.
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
                    // ADR-0073: maxItems() is where `array|max:6` comes from.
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
                        // THE CASE ADR-0073 EXISTS FOR. Required, and absent from
                        // any row that is not charged by the hour, so the rule is
                        // compiled per row against that row's own `kind`: row 0
                        // can fail `required` while row 1 has no such rule at all.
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
     * ADR-0074 Part 0c: the saved order form, extracted for the reason the
     * account form was, and with a defect fixed in the extraction.
     *
     * It used to POST to `oriel-reactive.store`, which binds
     * `ReactiveAccountRequest`, whose composed rules come from the ACCOUNT form.
     * Nothing on this form answers for `type`, and `type` is required there, so
     * pressing "Save order" was refused with a 422 keyed to a field this form
     * does not have. The reader saw nothing at all: no message, no alert, no
     * change. That is the forms contract broken on a shipped page
     * (`docs/05-forms/07-validation.md`, "a form may never hide a validation
     * failure"), and it is what the ADR-0074 notice draws when it happens.
     *
     * The notice is the safety net, not the fix. The fix is here: its own route
     * and its own request, so its rules come from its own schema.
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
     * ADR-0074: the form whose FormRequest and schema DISAGREE, which is the
     * state the orphan notice exists for.
     *
     * `OrphanNoticeRequest` composes these fields' rules, so the hidden branch
     * derives `exclude` exactly as ADR-0073 designed. Then the request OVERRIDES
     * that derived key with a bare `required`, which is the authority ADR-0005
     * gives it and the one case ADR-0073 D8 named as unrecoverable: the 422 comes
     * back keyed to `tax_reference`, and on the "Individual" branch there is no
     * `tax_reference` field on the page for the message to land on.
     *
     * Both branches ship, and each is the other's positive control. On "Company"
     * the field is on screen and the message is drawn beside it, the ordinary
     * path. On "Individual" nothing on the page answers for the key and the
     * form-level notice is the only thing between the reader and a save button
     * that silently does nothing.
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
     * ADR-0092. The two candidate types carry their own records, embedded on
     * the wire, which is the anchor slice's whole scope: no options route is
     * involved and no request is made to fill the second selector.
     */
    private static function assignableForm(): Form
    {
        return Form::make(route('oriel-reactive.assign', absolute: false))
            ->submitLabel('Save the assignment')
            ->schema([
                MorphToSelect::make('assignable')
                    ->label('Assigned to')
                    // ADR-0094. Two candidate types read better as a row of
                    // choices than as a dropdown, which is exactly the case v5
                    // ships this flag for. Only the TYPE half changes drawing;
                    // the record selector below it is the same select.
                    ->typeSelectToggleButtons()
                    ->types([
                        MorphToSelectType::make(User::class)
                            ->label('Person')
                            ->options(User::query()->orderBy('name')->pluck('name', 'id')->all()),
                        MorphToSelectType::make(Team::class)
                            ->label('Team')
                            ->options(Team::query()->orderBy('name')->pluck('name', 'id')->all()),
                    ]),
            ])
            ->fill(self::assignedTask()?->only(['assignable_type', 'assignable_id']) ?? []);
    }

    /**
     * The demo's record, resolved by key so the page and its controller cannot
     * disagree about which task they are assigning.
     *
     * NULLABLE on purpose. A `firstOrFail()` here 404s the whole page on an
     * unseeded database, which is what the Feature suite runs against, and a
     * demo that cannot render without seed data is a worse demo than one that
     * opens empty. The picker is fully usable with nothing filled in; only the
     * WRITE needs a target, so that is where the failure belongs.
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
                    // A FAILED submit redirects here, and a conditional form has to
                    // come back in the SHAPE the reader submitted or the messages
                    // have no fields to land on: the branch would collapse and an
                    // hours row would lose the very box the 422 is about, which is
                    // exactly the "a form may never hide a validation failure"
                    // contract that ADR-0073 makes the server keep. Laravel already
                    // flashes the body it refused, so seeding from it re-resolves
                    // every condition against the same values the rules were scoped
                    // by. Empty on any ordinary visit, where fill() is a no-op.
                    self::accountForm()->fill(self::refusedInput()),
                ]),

            Section::make('Delivery estimate')
                ->description('The modal re-evaluates on the server as you choose, like the form above. It leaves this page usable behind it, so you can keep editing the billing account while it is open.')
                ->schema([self::estimateAction()]),

            Section::make('Recent orders')
                ->description('Each row opens its own refund modal. Choosing "Something else" asks for a note, and the refund goes to the row you opened.')
                ->schema([self::ordersTable()]),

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
                    self::savedOrderForm(),
                ]),

            // ADR-0074: the safety net, dogfooded. Choose "Individual" and save:
            // the request requires a field the schema has hidden, so the 422 has
            // nothing on the page to land on, and the notice is what a reader
            // gets instead of a button that does nothing. Choose "Company" and
            // the same rule draws its message beside the field, which is the
            // positive control that the notice is not simply always on.
            // ADR-0092: the polymorphic picker, which is this page's mechanism
            // wearing a field's name. Nothing client-side knows that the second
            // selector depends on the first: the key selector's options are a
            // closure over the type selector's value, so every change is one
            // ordinary reactive round trip and the server decides what the
            // second list holds.
            Section::make('Who a task is assigned to')
                ->description('Two selectors over one polymorphic relation. Choosing a kind re-scopes the records below it, and the record selector stays disabled until there is a kind for it to belong to.')
                ->schema([
                    self::assignableForm(),
                ]),

            Section::make('When a rule outlives its field')
                ->description('This form\'s request deliberately disagrees with its schema. Saving as an individual is refused for a field that is not on screen, which is the one case a message cannot be drawn beside its own field.')
                ->schema([
                    self::orphanNoticeForm()->fill(self::refusedInput()),
                ]),
        ];
    }
}
