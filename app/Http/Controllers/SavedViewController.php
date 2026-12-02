<?php

namespace App\Http\Controllers;

use App\Models\SavedView;
use App\Pages\OrielColumnGroupsPage;
use App\Pages\OrielDeferLoadingPage;
use App\Resources\UserResource;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Oriel\Oriel\Notifications\Notification;

/**
 * The saved-view write side. Core owns the boundary and this controller the write:
 * `validateSavedView()` refuses, or hands back exactly what may be stored, captured canonically
 * through the table's resolvers, so this file never parses a query string.
 *
 * The label is validated here: a view's name is ordinary user input with ordinary rules, which the
 * application owns.
 */
class SavedViewController extends Controller
{
    /**
     * Saving a view. An ordinary Inertia POST rather than a non-visit write, so
     * the redirect back re-renders the table with the new view already in its
     * list, which is why there is no second copy of that list to reconcile. The table key comes from
     * the route's own default, never the request, and picks the table the view is captured against.
     */
    public function store(Request $request, string $tableKey = 'members'): RedirectResponse
    {
        $table = match ($tableKey) {
            'members' => UserResource::getTable(),
            OrielColumnGroupsPage::VIEWS_TABLE_KEY => OrielColumnGroupsPage::projectsTable(),
            OrielDeferLoadingPage::VIEWS_TABLE_KEY => OrielDeferLoadingPage::projectsTable(),
            default => abort(404),
        };
        $viewer = $request->user();

        $validated = $request->validate([
            'label' => [
                'required',
                'string',
                'max:60',
                // Two views with the same name are indistinguishable in the
                // picker, which is the reader-facing half of the same reason core
                // refuses two views sharing a KEY at construction.
                Rule::unique('saved_views', 'label')->where('table_key', $tableKey)->where('user_id', $viewer?->id),
            ],
        ]);

        try {
            $captured = $table->validateSavedView($request);
        } catch (AuthorizationException $exception) {
            return $this->refuse($exception->getMessage());
        }

        SavedView::create([
            'table_key' => $tableKey,
            'user_id' => $viewer?->id,
            'label' => $validated['label'],
            'parameters' => $captured['parameters'],
            'columns' => $captured['columns'] ?? null,
            'is_default' => false,
            'shared' => false,
        ]);

        Notification::make()
            ->title('View saved')
            ->body(sprintf('"%s" is in your views list.', $validated['label']))
            ->success()
            ->send();

        return back();
    }

    /**
     * Deleting a view. The boundary resolves the key against the table's OWN
     * registered list, so this route cannot be pointed at a view the reader was
     * never served, and then the app's own ownership rule decides.
     */
    public function destroy(Request $request, string $key): RedirectResponse
    {
        $table = UserResource::getTable();

        try {
            $view = $table->validateSavedViewDeletion($request, $key);
        } catch (AuthorizationException $exception) {
            return $this->refuse($exception->getMessage());
        }

        $label = SavedView::query()->whereKey($view->key())->first()->label ?? $view->key();

        SavedView::query()->whereKey($view->key())->delete();

        Notification::make()
            ->title('View deleted')
            ->body(sprintf('"%s" is no longer in your views list.', $label))
            ->success()
            ->send();

        return back();
    }

    /**
     * A refusal is flashed like any notification and the reader stays put. A non-visit write would
     * answer 403; this is an ordinary visit, so it says so in the ordinary place.
     */
    private function refuse(string $message): RedirectResponse
    {
        Notification::make()
            ->title('Not allowed')
            ->body($message)
            ->danger()
            ->send();

        return back();
    }
}
