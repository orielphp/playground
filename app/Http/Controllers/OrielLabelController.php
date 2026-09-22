<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreateLabelRequest;
use App\Models\Label;
use Illuminate\Http\RedirectResponse;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Results\CreatedOption;

/**
 * ADR-0093's endpoint, and it is the SAME endpoint an ordinary create-option
 * modal posts to. "Create & create another" adds no write path: it re-fires this
 * exact POST with this exact body shape, differing only in what the client does
 * after the pair comes back. The handler cannot tell the two apart and does not
 * need to, which is what keeps it presentation-agnostic (ADR-0018 A1).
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
