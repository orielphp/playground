<?php

namespace App\Http\Requests;

use App\Pages\OrielReactivePage;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Schema\Components\Form;

/**
 * Conditional fields, composed. The server never trusts the client's visibility verdict: the form
 * is handed this request, seeds the posted body as its state, and re-evaluates every condition
 * through the same `Get` machinery a reactive round trip uses. A field computed as hidden derives
 * `exclude`, so its key leaves `validated()` and none of its rules fire.
 *
 * The condition is written once, as `visible()` in the schema. Every key below replaces the
 * derived entry for that key, including a derived `exclude`. A `required` rule on a conditionally
 * absent field would break the contract that a form never hides a validation failure;
 * `lines.*.hours` exists only on rows charged by the hour, so its rule is compiled per submitted
 * row.
 */
class ReactiveAccountRequest extends SchemaFormRequest
{
    /**
     * Named rather than left to `UrlGenerator::previous()`, which prefers the Referer. A `live()`
     * choice visits the page's POST-only re-evaluation endpoint (`{uri}/_oriel/reactive`), which
     * becomes the Referer of the submit that follows, so a failed submit would redirect there and
     * the GET would 405 instead of showing the validation messages.
     * `OrielReactiveController::store()` names its route for the same reason.
     *
     * @var string
     */
    protected $redirectRoute = 'oriel-reactive';

    protected function schema(): Form
    {
        return OrielReactivePage::accountForm();
    }

    /**
     * What the schema cannot know, and nothing else. `type`, `billing_period`, `country` and
     * `lines.*.kind` are static-list Selects whose `in` rule is derived, as are the branch fields'
     * `required`, the length ceilings, `array|max:6` on the lines, and the branch exclusion.
     * `currency` is the one left: a TextInput a server-side hook writes into, with no option list
     * to derive a whitelist from.
     *
     * @return array<string, mixed>
     */
    protected function ownRules(): array
    {
        return [
            'currency' => ['nullable', 'in:GBP,EUR,USD'],
        ];
    }
}
