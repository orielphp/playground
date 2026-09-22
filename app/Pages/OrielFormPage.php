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

    /**
     * ADR-0073: the contact form, extracted so `ContactFormRequest` can compose
     * the rules these fields declare instead of restating them.
     *
     * The split it demonstrates is the one an author has to make field by field.
     * `required()` and `maxLength()` are declarations the form owns and the
     * request no longer repeats; a stored FORMAT (`date_format`), a pattern, and
     * a numeric floor are the application's, and they stay in the request's own
     * `ownRules()`, where they win over anything derived.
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
                    // ADR-0085's field wrapper bag, RAW as elected. This is a
                    // `data-` hook for the page's own scripts and for the browser
                    // suite, which is the ordinary use; the channel would carry an
                    // `onclick` just as happily, and that is the trust it asks for.
                    ->extraFieldWrapperAttributes([
                        'data-testid' => 'contact-name-wrapper',
                        'data-demo-field' => 'name',
                    ]),
                TextInput::make('email')
                    ->label('Email address')
                    ->placeholder('ada@example.com')
                    ->helperText('We will only use this to reply.')
                    // ADR-0060: the affixes ride the shared concern,
                    // so the same six setters work on the select and
                    // the pickers below without a second emitter.
                    ->prefixIcon('mail')
                    // ADR-0073 amendment: email() is inputType('email') plus
                    // the `email` rule, in v5's own pairing. Before it, this
                    // read inputType('email') and ContactFormRequest carried an
                    // 'email' key whose comment explained that an address
                    // FORMAT was Laravel's rule and not something a text input
                    // could declare. It is now, so both the call and that key
                    // are gone from where they were duplicated.
                    ->email()
                    ->inputMode('email')
                    ->maxLength(120)
                    ->required()
                    ->live(onBlur: true),
                // The affix pair a currency field is the archetype
                // for, and the one place a suffix carries meaning
                // rather than decoration. It is LEFT HERE beside the
                // real Currency field below rather than replaced by
                // it, because the contrast is the demo: this one is a
                // number input wearing a currency costume, and the
                // one under it knows what a currency is.
                TextInput::make('budget')
                    ->label('Budget')
                    ->prefix('$')
                    ->suffix('USD')
                    ->inputType('number')
                    ->inputMode('decimal')
                    ->step('0.01')
                    // ADR-0081. The hint family, in the shape the live consumer
                    // actually uses: a help icon beside the label whose tooltip
                    // is also its accessible name. All 21 of the consumer's labelled
                    // field templates draw exactly this, through one shared
                    // macro, and it is the only extra-content position that has
                    // measured demand behind it.
                    ->hint('Optional')
                    ->hintIcon('circle-question-mark', 'A rough range is enough. We use it to size the proposal.')
                    // ADR-0081. Two of the ten positions, carrying whole nodes
                    // rather than strings, which is what makes them different
                    // from helperText(). The badge sits inline after the label;
                    // the note sits below the control, where helperText() also
                    // renders, so the two are visibly the same region.
                    ->afterLabel([Badge::make('Ballpark')->color('info')])
                    ->belowContent([Text::make('We never share this with anyone outside the proposal team.')->color('gray')]),
                // ADR-0076. The amount is a DECIMAL STRING in major
                // units on the wire; the symbol, the grouping and the
                // two decimals NZD implies are all derived from the
                // code by the client, so none of them is sent. What
                // the reader sees is "$1,234.50" and what the body
                // carries is "1234.50", which is the whole point.
                Currency::make('retainer')
                    ->label('Monthly retainer')
                    ->currency('NZD')
                    ->locale('en-NZ')
                    ->helperText('Formatted as you type; submitted as a plain decimal.'),
                // ADR-0076. No node of its own: this IS a Select with
                // a curated option source, so the wire carries
                // `type: "select"`. searchable() is the author's call
                // rather than the factory's, and 249 options is
                // exactly when to make it.
                Country::make('country')
                    ->label('Country')
                    ->placeholder('Where are you based?')
                    ->searchable(),
                // ADR-0076. A native picker beside a number input,
                // submitting one canonical E.164 string. No library:
                // per-country validity is the FormRequest's job, and
                // ownRules() below is where it lives.
                Phone::make('phone')
                    ->label('Phone')
                    ->defaultCountry('NZ')
                    ->countries(['NZ', 'AU', 'GB', 'US'])
                    ->helperText('Digits only reach the server, dial code included.'),
                Select::make('topic')
                    ->label('Topic')
                    ->placeholder('What is this about?')
                    // ADR-0017 D2 demo: config is read at serialization
                    // through this closure, not at construction.
                    ->options(fn () => config('playground.contact_topics'))
                    ->required()
                    ->live(onBlur: true),
                // ADR-0093: the SECOND submit, and a multiple() select is the
                // only shape that draws it. v5 gates it there because a
                // multi-select APPENDS a created option while a single one
                // REPLACES, so a second create on a single select would
                // silently discard the first.
                //
                // IT SITS ON THIS FORM RATHER THAN ON A RESOURCE, and that is
                // the honest place for it: the enclosing form persists nothing,
                // so the create-option POST is the only write on the page and
                // the affordance is what the demo is about. Putting it on the
                // project form made `label_ids` a column that does not exist.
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
                    // ADR-0060: rows() is the STARTING height under
                    // autosize, which is v5's meaning for it too.
                    ->rows(3)
                    ->autosize()
                    ->maxLength(500)
                    ->required()
                    ->rules(['string']),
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
                // ADR-0066: seconds(false) shortens what is STORED, not
                // only what is shown, so this field's rule is
                // `date_format:Y-m-d H:i` and not `Y-m-d H:i:s`.
                DateTimePicker::make('call_at')
                    ->label('Best time to call')
                    ->seconds(false)
                    ->minutesStep(15),
                // The other half of the storage contract on one page:
                // format() elects the T separator the HTML5 control
                // itself uses, so this field stores
                // `2026-08-14T09:30:00` where call_at above stores
                // `2026-08-14 09:30`. Two pickers, two contracts, two
                // different date_format rules — which is the whole
                // reason the format has to be declarable rather than
                // assumed. native(false) also makes this the vendored
                // calendar-plus-time panel, where displayFormat is read.
                DateTimePicker::make('follow_up_at')
                    ->label('Follow-up slot')
                    ->native(false)
                    ->format('Y-m-d\TH:i:s')
                    ->displayFormat('D j M Y, H:i')
                    ->placeholder('Choose a follow-up slot'),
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
