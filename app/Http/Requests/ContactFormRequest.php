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
            'call_at' => ['nullable', 'date'],
            'reminder_at' => ['nullable', 'date_format:H:i'],
            'brand_colour' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            // Nullable rather than required: a Hidden always submits its
            // default from the real form, but this rule is not where that is
            // proven. A browser test asserts the value the CLIENT actually sends
            // (rule 9), which is the honest assertion; a required rule here would
            // only prove that the test's own payload included it.
            'source' => ['nullable', 'string', 'in:playground-form'],
        ];
    }
}
