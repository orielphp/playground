<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ContactFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'topic' => ['required', 'string', 'in:sales,support,feedback'],
            'message' => ['required', 'string', 'max:2000'],
            'subscribe' => ['boolean'],
            // The ADR-0049 leaf fields. The FormRequest is the sole validation
            // authority (ADR-0005), so these rules live here and not on the
            // fields, exactly as every other field's do.
            // ADR-0066: each picker's rule names the format that field STORES, and
            // `date_format` is the authority for it (ADR-0005 keeps validation
            // here). These three are deliberately all different, because the three
            // fields declare three different contracts.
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
            // ADR-0060. maxLength()/minLength() on the field are the browser's
            // own attributes and constrain typing only; these are what actually
            // decides what the server accepts, which is the whole point of
            // ADR-0005 and the reason the two are not the same thing.
            'budget' => ['nullable', 'numeric', 'min:0'],
            // Deliberately NOT 'accepted': the tuner this field demonstrates is
            // inline(false), and making the demo form's submit conditional on a
            // new box would change what every other test on this page posts.
            'terms' => ['boolean'],
            // Nullable rather than required: a Hidden always submits its
            // default from the real form, but this rule is not where that is
            // proven. A browser test asserts the value the CLIENT actually sends
            // (rule 9), which is the honest assertion; a required rule here would
            // only prove that the test's own payload included it.
            'source' => ['nullable', 'string', 'in:playground-form'],
        ];
    }
}
