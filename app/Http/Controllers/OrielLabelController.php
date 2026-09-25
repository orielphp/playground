<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreateLabelRequest;
use App\Models\Label;
use Illuminate\Http\RedirectResponse;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Results\CreatedOption;

/**
 * The create-option endpoint. "Create & create another" adds no write path: it re-fires this exact
 * POST and differs only in what the client does after the pair comes back, so the handler cannot
 * tell the two apart and need not.
 */
class OrielLabelController extends Controller
{
    public function store(CreateLabelRequest $request): RedirectResponse
    {
        $label = Label::create($request->validated());

        CreatedOption::make($label->getKey(), $label->name)->send();

        Notification::make()
            ->title('Label created')
            ->body("{$label->name} is ready to apply.")
            ->success()
            ->send();

        return back();
    }
}
