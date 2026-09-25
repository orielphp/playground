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
            // Application code on purpose: a notification bell lives in the shell, outside any
            // envelope, and Oriel has no shell, so the bell is this shared prop plus the app's own
            // layout. A closure prop rather than Inertia::optional(), because the badge sits in
            // the persistent layout and must be right on every visit; the cost is one indexed
            // COUNT per request.
            'unreadNotifications' => fn (): int => NotificationsTable::query()->whereNull('read_at')->count(),
        ];
    }
}
