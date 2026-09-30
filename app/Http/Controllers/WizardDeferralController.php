<?php

namespace App\Http\Controllers;

use App\Http\Requests\WizardDeferralRequest;
use Illuminate\Http\RedirectResponse;
use Oriel\Oriel\Notifications\Notification;

class WizardDeferralController extends Controller
{
    /** A Next reaches this as a precognitive request, which aborts after validation. */
    public function store(WizardDeferralRequest $request): RedirectResponse
    {
        Notification::make()->title('Order placed')->body('Three steps, one of them loaded on arrival.')->success()->send();

        return redirect()->route('oriel-wizard-deferral');
    }
}
