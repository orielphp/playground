<?php

namespace App\Http\Requests;

use App\Pages\OrielWizardDeferralPage;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Schema\Components\Form;

/**
 * The rules are composed from the whole schema, the withheld Billing step included, so a submit
 * that never saw the step still fails its `required` rule. Next on a step is a Precognition
 * validate-only request to this route, scoped to that step's field names.
 */
class WizardDeferralRequest extends SchemaFormRequest
{
    /** @var string */
    protected $redirectRoute = 'oriel-wizard-deferral';

    protected function schema(): Form
    {
        return OrielWizardDeferralPage::orderForm();
    }
}
