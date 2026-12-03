<?php

namespace App\Http\Requests;

use App\Pages\OrielInlineLabelPage;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Schema\Components\Form;

/** Every rule is declared on the page's fields and composed from there. */
class InlineLabelRequest extends SchemaFormRequest
{
    protected function schema(): Form
    {
        return OrielInlineLabelPage::form();
    }
}
