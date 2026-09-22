<?php

namespace App\Http\Requests;

use App\Pages\OrielFormPage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Oriel\Oriel\Http\Concerns\ComposesSchemaValidation;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Support\Countries;

/**
 * ADR-0073's SECOND authoring path: the trait on a request that keeps its own
 * parent. `SchemaFormRequest` (which `ReactiveAccountRequest` and
 * `StoreProjectRequest` extend) is only this trait with the base class already
 * chosen, so a request with a parent of its own composes exactly the same way.
 *
 * WHAT MOVED. `required()` on name, email, topic and message, `maxLength()` on
 * three of them, and the topic Select's static option list are declared once, on
 * the fields, and composed from there — so this class no longer restates them and
 * the two cannot drift.
 *
 * WHAT MOVED SINCE, on 2026-09-08: the whole `email` key, once the field could
 * say `email()`. That is the shape to expect as the schema learns to declare
 * more — a key leaves this method when the field can hold it, rather than
 * being restated in both places.
 *
 * WHAT DID NOT MOVE, and why. Everything in ownRules() below is knowledge the
 * schema does not hold: what a stored datetime STRING must look like, what a
 * colour must look like, that a budget cannot be negative, and which single value
 * a Hidden is allowed to carry. Each of those keys wins over the derived entry for
 * the same key (ADR-0005's authority line, unchanged).
 */
class ContactFormRequest extends FormRequest
{
    use ComposesSchemaValidation;

    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return OrielFormPage::contactForm();
    }

    /**
     * @return array<string, mixed>
     */
    protected function ownRules(): array
    {
        return [
            // THE `email` KEY IS GONE FROM HERE (2026-09-08), and its own
            // comment is why. It read: "An address FORMAT is Laravel's rule,
            // not a declaration a text input can carry, so this key replaces
            // the derived required|max:120 and restates both halves rather
            // than losing them." A text input CAN carry it now — `email()` on
            // the field is v5's pairing of the type attribute with the `email`
            // rule — so the field declares all three and this class no longer
            // restates two of them to reach the third.
            // ADR-0066: each picker's rule names the format that field STORES, and
            // `date_format` is the authority for it. These three are deliberately
            // all different, because the three fields declare three different
            // contracts.
            //
            // A tolerant `date` rule used to sit on call_at, and that is exactly
            // how the T-versus-space disagreement stayed invisible: a tolerant rule
            // absorbs either separator, so nothing ever failed and nothing was ever
            // right. Naming the format is what makes a wrong one a 422.
            //
            // seconds(false) on the field means the stored string carries no
            // seconds, so the rule must not ask for them.
            'call_at' => ['nullable', 'date_format:Y-m-d H:i'],
            // format('Y-m-d\TH:i:s') on the field. Note the escape: in a
            // single-quoted PHP string `\T` is the date() escape for a literal T,
            // which is what makes this rule match and `Y-m-d H:i:s` not.
            'follow_up_at' => ['nullable', 'date_format:Y-m-d\TH:i:s'],
            // H:i, not H:i:s, because this TimePicker hides its seconds and so
            // stores none. Getting this wrong is a 422 on submit and nothing else,
            // which is exactly how the browser layer caught it the first time.
            'reminder_at' => ['nullable', 'date_format:H:i'],
            'brand_colour' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            // ADR-0060. maxLength()/minLength() on a field are the browser's own
            // attributes AND, since ADR-0073, the composed `max:`/`min:` rules. A
            // numeric floor is neither: nothing on a text input declares it.
            'budget' => ['nullable', 'numeric', 'min:0'],
            // Deliberately NOT 'accepted': the tuner this field demonstrates is
            // inline(false), and making the demo form's submit conditional on a
            // new box would change what every other test on this page posts.
            'terms' => ['boolean'],
            'subscribe' => ['boolean'],
            // Nullable rather than required: a Hidden always submits its default
            // from the real form, but this rule is not where that is proven. A
            // browser test asserts the value the CLIENT actually sends (rule 9),
            // which is the honest assertion; a required rule here would only prove
            // that the test's own payload included it. The `in` is the
            // application's: a Hidden has no option list to derive one from.
            'source' => ['nullable', 'string', 'in:playground-form'],
            // ADR-0076, and the same shape ADR-0066 established for the pickers:
            // each field's rule NAMES THE VALUE CONTRACT the field declares, and
            // the FormRequest is where that naming is enforced.
            //
            // A currency amount is a decimal string in MAJOR units, so the rule
            // is numeric with a bounded scale. `decimal:0,2` is what makes a
            // formatted "1,234.50" a 422 rather than a silent 1: if the field
            // ever submitted its DISPLAY string instead of its canonical one,
            // this rule is the thing that would say so.
            'retainer' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            // A country is an ISO 3166-1 alpha-2 code, and Oriel ships the list
            // the picker was built from, so the whitelist is derived from the
            // same source rather than restated. This is the `in` a Select with a
            // static option list would derive on its own; it is written out here
            // because the point of the row is that the CODE is the contract.
            'country' => ['nullable', 'string', Rule::in(Countries::codes())],
            // A phone number is canonical E.164: a plus, then digits, nothing
            // else. Per-country VALIDITY is deliberately not asserted — that is
            // what libphonenumber would buy and what ADR-0076 declined to add,
            // on the grounds that an application wanting it reaches for
            // propaganistas/laravel-phone here, in exactly this method, which is
            // where the consumer that motivated the field puts it too.
            'phone' => ['nullable', 'string', 'regex:/^\+[0-9]{6,15}$/'],
            // ADR-0093. The derived `in` rule comes off the field's own option
            // list, and that list is the labels table, so it grows every time
            // the create-option modal is used. This rule is the SHAPE, which no
            // option list declares.
            'label_ids' => ['nullable', 'array', 'max:10'],
        ];
    }
}
