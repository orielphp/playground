<?php

namespace App\Rules;

use App\Schema\AddressField;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * One rule over the whole address value, the shape the live consumer's server uses (`['array', new
 * <its address rule>(...)]` on one field name). It ships beside the per-part rules: this one reports
 * under the field's own key, those under dotted child keys, and the field aggregates both, so the
 * demo proves both halves of the error contract.
 */
final readonly class PostalAddress implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value)) {
            return;
        }

        $unknown = array_diff(array_keys($value), AddressField::PARTS);

        if ($unknown !== []) {
            $fail('An address carries only its declared parts.');

            return;
        }

        $filled = array_filter(
            $value,
            static fn (mixed $part): bool => is_string($part) && trim($part) !== '',
        );

        // A part-by-part rule cannot express this: it is about the value as a
        // whole, which is exactly why the consumer's own server keeps one rule
        // over the object beside its per-part checks.
        if ($filled !== [] && count($filled) < 2) {
            $fail('An address needs more than one part filled in to be deliverable.');
        }
    }
}
