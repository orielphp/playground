<?php

namespace App\Http\Requests;

use App\Pages\OrielReactivePage;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Schema\Components\Form;

/**
 * ADR-0073: the composed shape of ADR-0048 D2's conditional-field problem.
 *
 * THE SERVER STILL NEVER TRUSTS THE CLIENT'S VISIBILITY VERDICT. That invariant is
 * the half of ADR-0048 D2 that survives its amendment, and it is exactly how the
 * derived exclusion works: the form is handed THIS REQUEST, seeds the posted body
 * as its state, and re-evaluates every condition server side through the same
 * `Get` machinery a reactive round trip uses. A field the server computes as
 * hidden derives `exclude`, so its key is dropped from `validated()` and none of
 * its rules can fire. Nothing the browser claims about what was on screen is read
 * anywhere in that path.
 *
 * WHAT CHANGED is only who writes the condition down. It used to be written twice,
 * once as `visible()` in the schema and once as `Rule::excludeIf` here, and the
 * second copy is gone: the rules are composed from the schema that already carries
 * it. Nothing about the authority moved (ADR-0005) — every key below REPLACES the
 * derived entry for that key, including a derived `exclude`.
 *
 * WHY IT MATTERS BEYOND TIDINESS: the forms documentation makes it a contract that
 * "a form may never hide a validation failure". A `required` rule on a
 * conditionally-absent field breaks exactly that contract, because the 422 comes
 * back keyed to a field with nothing on screen to draw it on. `lines.*.hours` is
 * the sharpest case on the page: it is required, and it exists only on the rows
 * that are charged by the hour, so the rule is compiled per submitted row rather
 * than once for the field.
 */
class ReactiveAccountRequest extends SchemaFormRequest
{
    /**
     * A DEFECT THIS SESSION FOUND, and the same one the controller's success path
     * already sidesteps, on the half nothing had ever exercised.
     *
     * `ValidationException` redirects to `UrlGenerator::previous()`, which prefers
     * the request's Referer over the session's stored previous URL. A `live()`
     * choice on this page sends an Inertia visit to the page's POST-ONLY
     * re-evaluation endpoint (`Page::route()`'s `{uri}/_oriel/reactive`), and that
     * visit becomes the browser's location, so it is the Referer on the submit
     * that follows. A failed submit therefore redirected THERE, and the browser's
     * GET of a POST-only route is a 405 rendered as Inertia's error modal instead
     * of the validation messages. Every existing test submitted a VALID reactive
     * form, so the 405 sat on the one path none of them took; the browser test
     * that now stages an invalid submit is what walked into it.
     *
     * Naming the route sidesteps Referer trust entirely, exactly as
     * `OrielReactiveController::store()` does for the success path.
     *
     * @var string
     */
    protected $redirectRoute = 'oriel-reactive';

    protected function schema(): Form
    {
        return OrielReactivePage::accountForm();
    }

    /**
     * What the schema cannot know, and nothing else.
     *
     * `type`, `billing_period`, `country`, `lines.*.kind` are all Selects with a
     * STATIC option list, so their `in` rule is derived from that list and writing
     * it again here would only invite the two to drift. Same for `required` on the
     * two branch fields, for `max:32` on the VAT number, `max:120` on a line's
     * description, `array|max:6` on the lines themselves, and the whole of the
     * branch exclusion.
     *
     * `currency` is the one left: it is a TextInput that a server-side hook writes
     * into, so it has no option list to derive a whitelist from, and what the
     * server will accept in it is the application's business rather than the
     * field's.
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
