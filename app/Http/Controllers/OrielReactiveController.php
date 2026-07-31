<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReactiveAccountRequest;
use Illuminate\Http\RedirectResponse;
use Oriel\Oriel\Notifications\Notification;

class OrielReactiveController extends Controller
{
    public function store(ReactiveAccountRequest $request): RedirectResponse
    {
        // The interesting assertion is which KEYS survive validation: a field the
        // schema hid never submits, and ADR-0048 D2's Rule::excludeIf drops any
        // rule that named one, so validated() is the branch the reader actually
        // filled in and nothing else.
        $validated = $request->validated();

        Notification::make()
            ->title('Account saved')
            ->body(sprintf('Stored %d field%s for %s account.',
                count($validated),
                count($validated) === 1 ? '' : 's',
                // "an individual" / "a company": the article follows the word, which
                // the first visual pass caught reading "a individual".
                match ($validated['type'] ?? null) {
                    'individual' => 'an individual',
                    'company' => 'a company',
                    default => 'a new',
                },
            ))
            ->success()
            ->send();

        return back();
    }
}
