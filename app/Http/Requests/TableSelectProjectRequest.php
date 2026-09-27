<?php

namespace App\Http\Requests;

use App\Pages\OrielTableSelectPage;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Schema\Components\Form;

/** Composed from the page's project form, so each field's own query refuses a forged key. */
class TableSelectProjectRequest extends SchemaFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return OrielTableSelectPage::projectForm(OrielTableSelectPage::project());
    }
}
