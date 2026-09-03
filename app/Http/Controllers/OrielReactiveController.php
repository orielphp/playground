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
        // schema hid never submits, and the rules the FormRequest composes from
        // that same schema derive `exclude` for it (ADR-0073, superseding the
        // hand-written Rule::excludeIf of ADR-0048 D2), so validated() is the
        // branch the reader actually filled in and nothing else — including,
        // per row, the hours of the lines that are charged by the hour.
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

        // NOT back(): Illuminate\Routing\UrlGenerator::previous() prefers the
        // request's Referer header over the session's stored previous URL, and
        // this page's own live round trip (ADR-0048) visits its reactive
        // re-evaluation endpoint (Page::route()'s POST-only
        // "{uri}/_oriel/reactive"), which becomes the browser's location and
        // therefore the Referer on every request after it, including this
        // submit. back() then redirects there, and following a POST-only route
        // with a GET is exactly the reported MethodNotAllowedHttpException.
        // Naming the page's own route sidesteps Referer trust entirely.
        return redirect()->route('oriel-reactive');
    }
}
