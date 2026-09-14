<?php

namespace App\Http\Requests;

use App\Rules\PostalAddress;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ProfileFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Real array and nested rules so the ADR-0027 D2 error paths are exercised
     * against a live server: a parent rule (skills max, interests array) emits a
     * parent key, and a wildcard rule (skills.* distinct) emits a dotted child
     * key (skills.1) that the renderer aggregates under the one field.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'birthday' => ['required', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:2025-12-31'],
            'reminder' => ['nullable', 'date_format:Y-m-d'],
            'contact_preference' => ['required', 'in:email,phone,none'],
            'interests' => ['array'],
            // The beta rule is here so a CHECKBOX LIST can fail on a child key
            // at all. Every other value the reader can send is one of the five
            // options, so `in:` alone can only ever be violated by a tampered
            // request or by an option retired after a profile was saved, which
            // left this field's ADR-0027 D2 child-error path unreachable from
            // the UI. That unreachability is why the aggregation defect fixed on
            // 2026-08-19 shipped: TagsInput and KeyValue both had browser-level
            // aggregation coverage and the checkbox list had none. The rule is a
            // real one rather than a hook: an invite-only programme cannot be
            // joined by someone who has asked never to be contacted.
            'interests.*' => ['string', 'in:news,offers,research,events,beta', function (string $attribute, mixed $value, Closure $fail): void {
                if ($value === 'beta' && $this->input('contact_preference') === 'none') {
                    $fail('The beta programme needs a contact preference we can reach you on.');
                }
            }],
            // ADR-0060: the locked key-value. The keys are the application's,
            // so the rule names them rather than accepting any map -- which is
            // what editableKeys(false) is claiming on the client, restated
            // here where it is actually enforced.
            'limits' => ['array'],
            'limits.seats' => ['nullable', 'numeric'],
            'limits.projects' => ['nullable', 'numeric'],
            'skills' => ['array', 'max:5'],
            'skills.*' => ['string', 'distinct', 'max:30'],
            'metadata' => ['array'],
            'metadata.*' => ['string', 'max:50'],
            // ADR-0079: the application-owned field's rules, and they are
            // ordinary FormRequest rules because that is the whole claim. The
            // field composes its own `required()`/`rules()` into the schema
            // walk, and this request still WINS over that composition, exactly
            // as it does for a core field (ADR-0073).
            //
            // Both halves are keyed deliberately. `address` carries the
            // whole-value rule, so its failure arrives under the field's own
            // key; `address.postcode` carries a per-part one, so its failure
            // arrives under a dotted CHILD key. The field displays both,
            // through the same aggregation a core compound field uses.
            'address' => ['array', new PostalAddress],
            'address.street' => ['nullable', 'string', 'max:120'],
            'address.city' => ['nullable', 'string', 'max:60'],
            'address.postcode' => ['nullable', 'string', 'max:10'],
            'address.country' => ['nullable', 'string', 'in:LK,NZ,AU,GB'],
        ];
    }
}
