<?php

namespace App\Http\Requests;

use App\Pages\OrielTableSelectPage;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Schema\Components\Form;

/**
 * Composed from the page's form, so the picker's own rule (the key must be one of the projects it
 * offers) is what refuses a forged or trashed project.
 */
class TableSelectTaskRequest extends SchemaFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return OrielTableSelectPage::form(OrielTableSelectPage::task());
    }
}
