<?php

namespace App\Http\Requests;

use App\Pages\OrielFormPage;
use Illuminate\Foundation\Http\FormRequest;
use Oriel\Oriel\Http\Concerns\ComposesSchemaValidation;
use Oriel\Oriel\Schema\Components\Form;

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
            // An address FORMAT is Laravel's rule, not a declaration a text input
            // can carry, so this key replaces the derived `required|max:120` and
            // restates both halves rather than losing them.
            'email' => ['required', 'email', 'max:120'],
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
        ];
    }
}
