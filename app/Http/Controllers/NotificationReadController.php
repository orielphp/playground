<?php

namespace App\Http\Controllers;

use App\Tables\NotificationsTable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Notifications\Notification;

/**
 * The two mark-as-read routes behind the notifications reader, ordinary application routes. Every
 * query starts from NotificationsTable::query(), which is scoped to the notifiable: marking rows
 * by id alone would let anyone stamp anyone else's notifications.
 */
class NotificationReadController extends Controller
{
    /**
     * The bulk action. Explicit mode marks the posted keys; all mode re-resolves the matching set
     * through the table definition the page rendered and subtracts the client's exclude list, so
     * the client never widens the set.
     */
    public function __invoke(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'mode' => ['required', 'in:explicit,all'],
            'records' => ['required_if:mode,explicit', 'prohibited_if:mode,all', 'array', 'min:1'],
            'records.*' => ['string'],
            'deselected' => ['array'],
            'deselected.*' => ['string'],
        ]);

        $query = NotificationsTable::query();

        if ($validated['mode'] === 'all') {
            $matching = NotificationsTable::make()->filteredQuery($request);

            if ($matching === null) {
                return back();
            }

            if (($validated['deselected'] ?? []) !== []) {
                $matching->whereKeyNot($validated['deselected']);
            }

            $query = $matching;
        } else {
            $query->whereKey($validated['records']);
        }

        // Only unread rows count: marking an already-read notification read
        // again is a no-op that would inflate the number reported back, and
        // Laravel's own markAsRead() is guarded the same way.
        $marked = (clone $query)->whereNull('read_at')->count();

        $query->whereNull('read_at')->update(['read_at' => now()]);

        return $this->flash($marked);
    }

    /**
     * Mark-all, the toolbar action. It needs no selection, because "every unread
     * notification" is a server-side set. It deliberately ignores the active
     * filter: "mark all as read" that left some unread would be a lie.
     */
    public function all(): RedirectResponse
    {
        $unread = NotificationsTable::query()->whereNull('read_at');

        $marked = (clone $unread)->count();

        $unread->update(['read_at' => now()]);

        return $this->flash($marked);
    }

    private function flash(int $marked): RedirectResponse
    {
        Notification::make()
            ->title($marked === 1 ? '1 notification marked as read' : $marked.' notifications marked as read')
            ->success()
            ->send();

        return back();
    }
}
