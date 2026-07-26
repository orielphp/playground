<?php

namespace App\Http\Controllers;

use App\Tables\NotificationsTable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Notifications\Notification;

/**
 * The two mark-as-read routes behind the ADR-0035 N5 reader. Both are ordinary
 * application routes: Oriel registers none, and a notifications table is not the
 * feature to start with.
 *
 * Every query in here starts from NotificationsTable::query(), which is scoped
 * to the notifiable. That is the point rather than a detail: a route that marked
 * rows by id alone would let anyone stamp anyone else's notifications, and the
 * ids are uuids in a shared table.
 */
class NotificationReadController extends Controller
{
    /**
     * The bulk action (ADR-0019 D3 envelope). Explicit mode marks the posted
     * keys; all mode re-resolves the matching set through the same table
     * definition the page rendered and subtracts the client's exclude list, so
     * the client never gets to widen the set.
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
