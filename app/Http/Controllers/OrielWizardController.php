<?php

namespace App\Http\Controllers;

use App\Http\Requests\SetupWizardRequest;
use Illuminate\Http\RedirectResponse;
use Oriel\Oriel\Notifications\Notification;

class OrielWizardController extends Controller
{
    /**
     * The ONE route the whole wizard uses (ADR-0041 P1). A step's "next" reaches
     * it as a precognitive request, which the dispatcher aborts after validation,
     * so this body runs on a real, fully valid submit only.
     */
    public function store(SetupWizardRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        Notification::make()
            ->title($validated['project'].' created')
            ->body('One route, one FormRequest, three gated steps.')
            ->success()
            ->send();

        return back();
    }
}
