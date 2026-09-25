<?php

namespace App\Http\Requests;

use App\Pages\OrielFormPage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Oriel\Oriel\Http\Concerns\ComposesSchemaValidation;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Support\Countries;

/**
 * The trait on a request that keeps its own parent: `SchemaFormRequest` is only this trait with
 * the base class chosen, so this composes the same way. `required()`, `maxLength()`, `email()` and
 * the topic Select's options are declared on the fields and composed from there.
 *
 * ownRules() holds what the schema does not: a stored datetime string's format, a colour's shape,
 * a non-negative budget, and the one value a Hidden may carry. Each key there wins over the
 * derived entry for the same key.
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
            // Each picker's rule names the format that field stores, with `date_format` as the
            // authority; the three differ because the three fields declare three contracts. A
            // tolerant `date` rule would absorb either separator, so a wrong format would never
            // fail. seconds(false) on this field means the stored string carries no seconds.
            'call_at' => ['nullable', 'date_format:Y-m-d H:i'],
            // format('Y-m-d\TH:i:s') on the field. Note the escape: in a
            // single-quoted PHP string `\T` is the date() escape for a literal T,
            // which is what makes this rule match and `Y-m-d H:i:s` not.
            'follow_up_at' => ['nullable', 'date_format:Y-m-d\TH:i:s'],
            // H:i, not H:i:s: this TimePicker hides its seconds and so stores none.
            'reminder_at' => ['nullable', 'date_format:H:i'],
            'brand_colour' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            // maxLength()/minLength() on a field compose `max:`/`min:` rules; a numeric floor is
            // nothing a text input declares.
            'budget' => ['nullable', 'numeric', 'min:0'],
            // Deliberately NOT 'accepted': the tuner this field demonstrates is
            // inline(false), and making the demo form's submit conditional on a
            // new box would change what every other test on this page posts.
            'terms' => ['boolean'],
            'subscribe' => ['boolean'],
            // Nullable rather than required: a browser test asserts the value the client actually
            // sends, which is the honest proof; a required rule would only prove the test's
            // payload included it. The `in` is the application's, since a Hidden has no option
            // list.
            'source' => ['nullable', 'string', 'in:playground-form'],
            // Each field's rule names the value contract the field declares. A currency amount is
            // a decimal string in major units; `decimal:0,2` makes a formatted "1,234.50" a 422
            // rather than a silent 1, so a field submitting its display string would be caught
            // here.
            'retainer' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            // A country is an ISO 3166-1 alpha-2 code, whitelisted from the list the picker was
            // built from. Written out, although a static Select would derive it, because the code
            // is the contract.
            'country' => ['nullable', 'string', Rule::in(Countries::codes())],
            // A phone number is canonical E.164: a plus, then digits. Per-country validity is not
            // asserted; an application wanting it adds propaganistas/laravel-phone here.
            'phone' => ['nullable', 'string', 'regex:/^\+[0-9]{6,15}$/'],
            // The derived `in` comes off the field's option list, the labels table, which grows
            // with every create-option use. This rule is the shape, which no option list declares.
            'label_ids' => ['nullable', 'array', 'max:10'],
        ];
    }
}
