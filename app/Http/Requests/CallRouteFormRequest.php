<?php

namespace App\Http\Requests;

use App\Pages\OrielCallRoutePage;
use Illuminate\Foundation\Http\FormRequest;
use Oriel\Oriel\Http\Concerns\ComposesSchemaValidation;
use Oriel\Oriel\Schema\Components\Form;

/** The call route page's field actions form: its rules, Reference's required() included, come from the schema. */
class CallRouteFormRequest extends FormRequest
{
    use ComposesSchemaValidation;

    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return OrielCallRoutePage::fieldActionsForm();
    }
}
