<?php

namespace App\Schema;

use Closure;
use Oriel\Oriel\Schema\Components\Fields\CustomField;

/**
 * An application-owned field, shaped after the live consumer: a fixed set of named parts under one
 * field name, with the server keying rules on that one name. So it is an object-valued leaf (one
 * name, a structured value), not a collection, and needs no machinery beyond the base.
 *
 * The consumer's Google Places adapter is not ported: that is a vendor integration rather than a
 * state shape, and a lookup would add a network seam to a form-binding demo.
 */
final class AddressField extends CustomField
{
    /**
     * The parts this field holds, which are also the dotted keys a failure
     * arrives under. Named here rather than left implicit because the
     * FormRequest keys its per-part rules by the same strings, and a pair of
     * lists that must agree is better read from one place.
     *
     * @var list<string>
     */
    public const array PARTS = ['street', 'city', 'postcode', 'country'];

    /**
     * The whole value, as one object. It is `default()` rather than a setter
     * per part for the same reason the wire carries one name: the parts are
     * positions inside a value, not fields of their own.
     *
     * @param  array<string, string>|Closure  $default
     */
    public function default(array|Closure $default): static
    {
        return $this->propUnlessResolved('default', $default, []);
    }

    /**
     * The country options the picker offers, as value => label. Author
     * configuration rather than reader state, so it rides the node.
     *
     * @param  array<string, string>|Closure  $countries
     */
    public function countries(array|Closure $countries): static
    {
        return $this->prop('countries', $countries);
    }

    protected function nodeType(): string
    {
        return 'playground:address';
    }
}
