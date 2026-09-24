<?php

namespace App\Http\Requests;

use App\Pages\OrielDeferredFormPage;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Schema\Components\Form;

/**
 * ADR-0103: the server's half of the pre-arrival answer. The rules are composed
 * from the whole schema, withheld section included, so a submit that arrives
 * without the budget fails its `required` rule however it was sent. The
 * renderer holds the submit until the section arrives; nothing in the request
 * can tell the server to skip it.
 */
class DeferredFormRequest extends SchemaFormRequest
{
    /**
     * Named rather than left to the Referer, which a live status change points
     * at the page's POST-only re-evaluation endpoint (see ReactiveAccountRequest).
     *
     * @var string
     */
    protected $redirectRoute = 'oriel-form-deferral';

    protected function schema(): Form
    {
        return OrielDeferredFormPage::projectForm(OrielDeferredFormPage::project());
    }
}
