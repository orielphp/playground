<?php

namespace App\Schema;

use Closure;
use Oriel\Oriel\Schema\Components\Fields\CustomField;

/**
 * An application-owned FIELD (ADR-0079 D1), and the port-shaped demo the record
 * is built against.
 *
 * The shape is taken from the live consumer rather than invented: its address
 * field holds a fixed set of named parts under ONE field name, and its own
 * server keys the rules on that one name too (`['array', new AddressValidator]`)
 * rather than on seven. So this is the OBJECT-VALUED LEAF — one name, a
 * structured value — and not the item-collection shape a repeater owns. It is
 * a leaf in every walk in the package, and it needs no machinery beyond the
 * base to be one.
 *
 * What it does NOT port is the Google Places adapter the consumer's own field
 * carries. That is a vendor integration rather than a state shape, and the
 * state shape is what this record is about; a lookup would add a second
 * network seam to a demo whose subject is form binding.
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
