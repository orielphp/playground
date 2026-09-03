<?php

namespace App\Http\Requests;

use App\Pages\OrielReactivePage;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Schema\Components\Form;

/**
 * ADR-0074 Part 0c: the saved order form's OWN request.
 *
 * It exists because sharing `ReactiveAccountRequest` was not a tidiness
 * question. That request composes its rules from the ACCOUNT form, whose `type`
 * select is required and whose key nothing on the saved order form answers for,
 * so every "Save order" press came back a 422 keyed to a field that is not on
 * that form. Nothing was drawn anywhere and the reader had no way forward, which
 * is the forms contract broken on a shipped page rather than in theory.
 *
 * A composed request is only as scoped as its schema, which is the general
 * lesson worth keeping: pointing two forms at one route points them at one set
 * of derived rules.
 */
class SavedOrderRequest extends SchemaFormRequest
{
    /**
     * The reactive page owns the redirect target for the reason
     * `ReactiveAccountRequest` documents: a live() choice makes the POST-only
     * re-evaluation endpoint the browser's Referer, and `back()` would follow it
     * with a GET.
     *
     * @var string
     */
    protected $redirectRoute = 'oriel-reactive';

    protected function schema(): Form
    {
        return OrielReactivePage::savedOrderForm();
    }
}
