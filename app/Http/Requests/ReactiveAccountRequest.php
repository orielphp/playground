<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * ADR-0048 D2: the documented pattern for a conditionally-required field.
 *
 * THE SERVER NEVER TRUSTS THE CLIENT'S VISIBILITY VERDICT. A hidden field does not
 * submit, which is what mechanism A gives structurally (the field is not on the
 * wire, so the renderer has no such field and posts no such key, and the transform
 * drops one that vanished mid-session). But a payload is a payload whatever the
 * browser believed, so the RULES are scoped here, on the server, from the same
 * submitted values the condition itself reads.
 *
 * `Rule::excludeIf` is what scopes them. It takes a bool or a `Closure(): bool`
 * (`Illuminate\Validation\Rule::excludeIf`), and when it excludes, the key is
 * dropped from the validated data and every remaining rule on it is skipped. So a
 * `required` on a field the reader could not see cannot fire.
 *
 * WHY THIS MATTERS BEYOND TIDINESS: the forms documentation makes it a contract
 * that "a form may never hide a validation failure". A `required` rule on a
 * conditionally-absent field breaks exactly that contract, because the 422 comes
 * back keyed to a field with nothing on screen to draw it on. Scoping the rule is
 * what keeps the promise.
 *
 * The condition is written twice, once in the schema and once here. That is the
 * honest price of keeping the FormRequest the single validation authority (ADR-0005
 * refuses field-level rules() for the same reason), and deriving these rules from
 * the schema is filed rather than built.
 */
class ReactiveAccountRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $isCompany = fn (): bool => $this->input('type') === 'company';
        $isIndividual = fn (): bool => $this->input('type') === 'individual';

        return [
            'type' => ['required', 'in:individual,company'],

            // Required, but only on the branch that shows them.
            'company_name' => [Rule::excludeIf(fn (): bool => ! $isCompany()), 'required', 'string', 'max:255'],
            'vat_number' => [Rule::excludeIf(fn (): bool => ! $isCompany()), 'nullable', 'string', 'max:32'],
            'full_name' => [Rule::excludeIf(fn (): bool => ! $isIndividual()), 'required', 'string', 'max:255'],

            'billing_period' => ['nullable', 'in:monthly,annual'],
            'country' => ['nullable', 'in:gb,fr,us'],
            'currency' => ['nullable', 'in:GBP,EUR,USD'],

            'lines' => ['array', 'max:6'],
            'lines.*.description' => ['nullable', 'string', 'max:120'],
            'lines.*.kind' => ['nullable', 'in:hours,fixed'],
            'lines.*.rate' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
