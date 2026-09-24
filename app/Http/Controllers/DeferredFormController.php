<?php

namespace App\Http\Controllers;

use App\Http\Requests\DeferredFormRequest;
use App\Pages\OrielDeferredFormPage;
use Illuminate\Http\RedirectResponse;
use Oriel\Oriel\Notifications\Notification;

class DeferredFormController extends Controller
{
    public function update(DeferredFormRequest $request): RedirectResponse
    {
        OrielDeferredFormPage::project()->update($request->validated());

        Notification::make()->title('Project saved')->success()->send();

        // The named route for the Referer reason DeferredFormRequest records.
        return redirect()->route('oriel-form-deferral');
    }
}
