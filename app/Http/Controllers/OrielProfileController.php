<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileFormRequest;
use Illuminate\Http\RedirectResponse;
use Oriel\Oriel\Notifications\Notification;

class OrielProfileController extends Controller
{
    public function store(ProfileFormRequest $request): RedirectResponse
    {
        // Validation runs on resolution of the FormRequest. A precognitive
        // request never reaches here (the dispatcher aborts after validation),
        // so this only executes on a real, valid submit.
        $request->validated();

        Notification::make()
            ->title('Profile saved')
            ->body('Your profile has been updated.')
            ->success()
            ->send();

        return back();
    }
}
