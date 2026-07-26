<?php

namespace App\Http\Middleware;

use App\Tables\NotificationsTable;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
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
            // ADR-0035 N5/DB5: THIS IS APPLICATION CODE, AND DELIBERATELY SO.
            // Oriel ships no bell, because a bell lives in the shell, outside
            // any envelope, and Oriel has never had a shell. The honest answer
            // to "where does the bell go" is: here, in your own shared prop and
            // your own layout, which is what this pair demonstrates.
            //
            // A closure prop, not Inertia::optional(): the badge is in the
            // persistent layout, so it has to be right on every visit, and
            // Inertia resolves a plain closure on every response. The cost is
            // one indexed COUNT per request, stated rather than hidden.
            'unreadNotifications' => fn (): int => NotificationsTable::query()->whereNull('read_at')->count(),
        ];
    }
}
