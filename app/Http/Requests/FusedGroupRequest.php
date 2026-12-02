<?php

namespace App\Http\Requests;

use App\Pages\OrielFusedGroupPage;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Schema\Components\Form;

/**
 * The country's options and the dates are declared on the page's fields and composed from there.
 * What stays: the length ceilings and the postcode's shape, which the page states only as helper
 * text, and the stay's end, a rule between two fields.
 */
class FusedGroupRequest extends SchemaFormRequest
{
    protected function schema(): Form
    {
        return OrielFusedGroupPage::form();
    }

    /** @return array<string, list<string>> */
    protected function ownRules(): array
    {
        return [
            'city' => ['required', 'string', 'max:80'],
            'area' => ['nullable', 'string', 'max:80'],
            'zip' => ['nullable', 'digits:5'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ];
    }
}
