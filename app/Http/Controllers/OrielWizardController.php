<?php

namespace App\Http\Controllers;

use App\Http\Requests\SetupWizardRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Oriel\Oriel\Notifications\Notification;

class OrielWizardController extends Controller
{
    /**
     * The one route the whole wizard uses. A step's Next reaches it as a precognitive request,
     * which the dispatcher aborts after validation, so this body runs only on a real, fully valid
     * submit.
     */
    public function store(SetupWizardRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        Notification::make()
            ->title(Arr::string($validated, 'project').' created')
            ->body('One route, one FormRequest, three gated steps.')
            ->success()
            ->send();

        return back();
    }
}
