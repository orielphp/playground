<?php

namespace App\Http\Controllers;

use App\Http\Requests\RichTailRequest;
use App\Pages\OrielRichTailPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\RichContent\RichContentRenderer;

class OrielRichTailController extends Controller
{
    public function store(RichTailRequest $request): RedirectResponse
    {
        /** @var array{body?: string|null} $data */
        $data = $request->validated();
        $body = (string) ($data['body'] ?? '');

        // Kept in the session, never in a table, and stored exactly as the editor sent it: the
        // display door is where it is sanitized, which the second section shows.
        session()->put(OrielRichTailPage::SESSION_KEY, $body);

        Notification::make()
            ->title('Content saved')
            ->body(Str::limit((new RichContentRenderer)->textColors(OrielRichTailPage::palette())->toText($body), 120))
            ->success()
            ->send();

        return back();
    }
}
