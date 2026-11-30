<?php

namespace App\Pages;

use App\Models\Label;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Badge;
use Oriel\Oriel\Schema\Components\Fields\Checkbox;
use Oriel\Oriel\Schema\Components\Fields\ColorPicker;
use Oriel\Oriel\Schema\Components\Fields\Country;
use Oriel\Oriel\Schema\Components\Fields\Currency;
use Oriel\Oriel\Schema\Components\Fields\DateTimePicker;
use Oriel\Oriel\Schema\Components\Fields\Hidden;
use Oriel\Oriel\Schema\Components\Fields\Phone;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\Textarea;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\TimePicker;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;

class OrielFormPage extends Page
{
    protected static ?string $title = 'Oriel Form';

    protected static ?string $navigationLabel = 'Form';

    protected static ?string $navigationIcon = 'text-cursor-input';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 200;

    /**
     * The contact form, extracted so `ContactFormRequest` can compose the rules these fields
     * declare. The split is made field by field: `required()` and `maxLength()` belong to the
     * form; a stored format (`date_format`), a pattern and a numeric floor are the application's,
     * in the request's `ownRules()`, where they win over anything derived.
     */
    public static function contactForm(): Form
    {
        return Form::make(route('oriel-form.store', absolute: false))
            ->submitLabel('Send message')
            ->resetOnSuccess()
            ->schema([
                TextInput::make('name')
                    ->label('Your name')
                    ->placeholder('Ada Lovelace')
                    ->maxLength(80)
                    ->required()
                    // A TYPE rule is a declaration too, and nothing about a text
                    // input implies it: without this, `max:80` would count the
                    // members of an array a hostile client posted instead of
                    // refusing it.
                    ->rules(['string'])
                    // v5's lever for a label that does not read as a noun in a
                    // sentence: the composed attribute defaults to the lowercased
                    // label, and "The your name field is required." is not English.
                    ->validationAttribute('name')
                    // The field wrapper bag, raw: a `data-` hook for the page's own scripts and
                    // the browser suite. The channel would carry an `onclick` as happily; that is
                    // the trust it asks for.
                    ->extraFieldWrapperAttributes([
                        'data-testid' => 'contact-name-wrapper',
                        'data-demo-field' => 'name',
                    ])
                    // The control's own bag, a separate element from the wrapper above.
                    ->extraInputAttributes([
                        'data-testid' => 'contact-name-input',
                        'data-demo-input' => 'name',
                    ]),
                TextInput::make('email')
                    ->label('Email address')
                    ->placeholder('ada@example.com')
                    ->helperText('We will only use this to reply.')
                    // The affixes ride a shared concern, so the same six setters work on the
                    // select and pickers below.
                    ->prefixIcon('mail')
                    // email() is inputType('email') plus the `email` rule, v5's pairing.
                    ->email()
                    ->inputMode('email')
                    ->maxLength(120)
                    ->required()
                    ->live(onBlur: true),
                // The currency affix pair, kept beside the real Currency field below because the
                // contrast is the demo: this is a number input wearing a currency costume, and the
                // one under it knows what a currency is.
                TextInput::make('budget')
                    ->label('Budget')
                    ->prefix('$')
                    ->suffix('USD')
                    ->inputType('number')
                    ->inputMode('decimal')
                    ->step('0.01')
                    // The hint family in the shape the live consumer uses: a help icon beside the
                    // label whose tooltip is also its accessible name, the one extra-content
                    // position with measured demand.
                    ->hint('Optional')
                    ->hintIcon('circle-question-mark', 'A rough range is enough. We use it to size the proposal.')
                    // Two of the ten positions, carrying whole nodes rather than strings, which is
                    // what separates them from helperText(). The badge sits inline after the
                    // label; the note sits below the control where helperText() renders, visibly
                    // the same region.
                    ->afterLabel([Badge::make('Ballpark')->color('info')])
                    ->belowContent([Text::make('We never share this with anyone outside the proposal team.')->color('gray')]),
                // The amount is a decimal string in major units on the wire; the symbol, grouping
                // and two decimals NZD implies are derived from the code by the client, so the
                // reader sees "$1,234.50" and the body carries "1234.50".
                Currency::make('retainer')
                    ->label('Monthly retainer')
                    ->currency('NZD')
                    ->locale('en-NZ')
                    ->helperText('Formatted as you type; submitted as a plain decimal.'),
                // No node of its own: this is a Select with a curated option source, so the wire
                // carries `type: "select"`. searchable() is the author's call, and 249 options is
                // when to make it.
                Country::make('country')
                    ->label('Country')
                    ->placeholder('Where are you based?')
                    ->searchable(),
                // A native picker beside a number input, submitting one canonical E.164 string. No
                // library: per-country validity is the FormRequest's job.
                Phone::make('phone')
                    ->label('Phone')
                    ->defaultCountry('NZ')
                    ->countries(['NZ', 'AU', 'GB', 'US'])
                    ->helperText('Digits only reach the server, dial code included.'),
                Select::make('topic')
                    ->label('Topic')
                    ->placeholder('What is this about?')
                    // Config is read at serialization through this closure, not at construction.
                    ->options(fn () => config('playground.contact_topics'))
                    ->required()
                    ->extraInputAttributes(['data-testid' => 'topic-control', 'data-demo-bag' => 'input'])
                    ->live(onBlur: true),
                // The second submit (create another), drawn only on a multiple() select, as v5
                // gates it: a multi-select appends a created option while a single one replaces,
                // so a second create would discard the first.
                //
                // On this form rather than a resource because the form persists nothing, so the
                // create-option POST is the page's only write.
                Select::make('label_ids')
                    ->label('Labels')
                    ->placeholder('Apply a label')
                    ->options(fn (): array => Label::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->multiple()
                    ->createOptionForm([
                        TextInput::make('name')->label('Label name')->required(),
                    ])
                    ->createOptionUrl(route('oriel-labels.store', absolute: false))
                    ->createOptionModalHeading('New label'),
                Textarea::make('message')
                    ->label('Message')
                    ->placeholder('How can we help?')
                    // rows() is the starting height under autosize, v5's meaning too.
                    ->rows(3)
                    ->autosize()
                    ->maxLength(500)
                    ->required()
                    ->rules(['string']),
                Toggle::make('subscribe')
                    ->label('Keep me posted about product news')
                    // The same four setters work on a ToggleColumn: one concern.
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
                // The leaf fields round-tripping through a real form, native controls by default;
                // the pickers accept native(false) for the vendored one. seconds(false) shortens
                // what is stored, not only what is shown, so this field's rule is
                // `date_format:Y-m-d H:i`.
                DateTimePicker::make('call_at')
                    ->label('Best time to call')
                    ->seconds(false)
                    ->minutesStep(15),
                // The other half of the storage contract: format() elects the T separator the HTML
                // control uses, so this stores `2026-08-14T09:30:00` where call_at stores
                // `2026-08-14 09:30`, two contracts with two date_format rules. native(false)
                // makes this the vendored calendar-plus-time panel, where displayFormat is read.
                DateTimePicker::make('follow_up_at')
                    ->label('Follow-up slot')
                    ->native(false)
                    ->format('Y-m-d\TH:i:s')
                    ->displayFormat('D j M Y, H:i')
                    ->placeholder('Choose a follow-up slot')
                    ->extraTriggerAttributes(['data-testid' => 'follow-up-trigger', 'data-demo-bag' => 'trigger']),
                TimePicker::make('reminder_at')
                    ->label('Daily reminder')
                    ->seconds(false),
                ColorPicker::make('brand_colour')
                    ->label('Your brand colour')
                    ->default('#2563eb'),
                // A Hidden carries a value the reader never sees. It refuses label() and
                // helperText() rather than accepting them and never drawing them.
                Hidden::make('source')->default('playground-form'),
                // The async options fetch fires per keystroke, so it is the non-visit call a rate
                // limiter catches. These two show it naming an expired session or a throttle and
                // staying usable, waiting out Retry-After on a throttle.
                Select::make('expired_options')
                    ->label('Options behind an expired session')
                    ->placeholder('Type to search')
                    ->optionsUrl(fn (): string => route('oriel-actions.failing', ['status' => 401], absolute: false)),
                Select::make('throttled_options')
                    ->label('Options behind a throttle')
                    ->placeholder('Type to search')
                    ->optionsUrl(fn (): string => route('oriel-actions.failing', ['status' => 429], absolute: false)),
            ]);
    }

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Section::make('Contact us')
                ->schema([
                    self::contactForm(),
                ]),
        ];
    }
}
