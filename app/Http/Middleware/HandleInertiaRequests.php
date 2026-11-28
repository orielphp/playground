<?php

namespace App\Http\Middleware;

use App\Tables\NotificationsTable;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Oriel\Oriel\Navigation\OrielNavigation;
use Oriel\Oriel\Notifications\DatabaseNotifications;

class HandleInertiaRequests extends Middleware
{
    /**
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            // A guest's bell in OrielShell's bell slot, linking the demo account's notifications page
            // (the shell's own bell draws only for a signed in reader). A closure rather than
            // Inertia::optional(), because the bell sits in the persistent layout and must be right
            // on every visit. The sidebar badge reads the same count, so a request pays one indexed
            // COUNT for both.
            'unreadNotifications' => NotificationsTable::unreadCount(...),
            // OrielShell's sidebar: one lazy prop, skipped by a partial reload that does not name it.
            ...OrielNavigation::share(),
            // The shell's bell and slide over for a signed in reader (the `?as=` demo reader here); null for a guest.
            ...DatabaseNotifications::share(),
        ];
    }
}
