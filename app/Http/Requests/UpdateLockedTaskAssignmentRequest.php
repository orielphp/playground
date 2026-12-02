<?php

namespace App\Http\Requests;

use App\Resources\LockedTaskResource;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Schema\Components\Form;

/** The locked picker's save: its type half is disabled on edit, so the record's stored type is what the key is judged against. */
class UpdateLockedTaskAssignmentRequest extends SchemaFormRequest
{
    protected function schema(): Form
    {
        return LockedTaskResource::prepareForm(LockedTaskResource::form(Form::make()));
    }
}
