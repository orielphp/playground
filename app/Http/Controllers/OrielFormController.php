<?php

namespace App\Http\Controllers;

use App\Http\Requests\ContactFormRequest;
use Illuminate\Http\RedirectResponse;
use Oriel\Oriel\Notifications\Notification;

class OrielFormController extends Controller
{
    public function store(ContactFormRequest $request): RedirectResponse
    {
        // Validation runs on resolution of the FormRequest. A precognitive
        // request never reaches here (the dispatcher aborts after
        // validation), so this only executes on a real, valid submit.
        $request->validated();

        Notification::make()
            ->title('Message sent')
            ->body('Thanks! We will reply within a day.')
            ->success()
            ->send();

        return back();
    }
}
