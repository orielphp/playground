<?php

namespace App\Http\Requests;

use App\Pages\OrielReactivePage;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Schema\Components\Form;

/**
 * The saved order form's own request. Sharing `ReactiveAccountRequest` would compose the account
 * form's rules, whose required `type` nothing on this form answers, so every save would 422 on a
 * field that is not there. A composed request is only as scoped as its schema: two forms on one
 * route share one set of derived rules.
 */
class SavedOrderRequest extends SchemaFormRequest
{
    /**
     * Named for the reason `ReactiveAccountRequest` documents: a live() choice makes the POST-only
     * re-evaluation endpoint the Referer, and `back()` would follow it with a GET.
     *
     * @var string
     */
    protected $redirectRoute = 'oriel-reactive';

    protected function schema(): Form
    {
        return OrielReactivePage::savedOrderForm();
    }
}
