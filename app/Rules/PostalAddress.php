<?php

namespace App\Rules;

use App\Schema\AddressField;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * One rule over the WHOLE address value, which is the shape the live consumer's
 * own server uses (`['array', new AddressValidator(...)]` on a single field
 * name, validating parts inside one rule).
 *
 * It ships beside the per-part rules rather than instead of them, and the pair
 * is the point: this one reports under the field's OWN key, the per-part rules
 * report under dotted CHILD keys, and an application-owned field aggregates
 * both through the same ADR-0027 D2 contract a core compound field uses. A
 * demo carrying only one of the two would leave half that contract unproven.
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
