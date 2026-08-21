<?php

namespace App\Http\Controllers;

use App\Models\SavedView;
use App\Resources\UserResource;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Oriel\Oriel\Notifications\Notification;

/**
 * The ADR-0069 demo's write side, and the point of it is how little there is.
 *
 * The division of labour is the ADR-0055/0067/0068 lineage unchanged: core owns
 * the boundary and this controller owns the write. `validateSavedView()` refuses,
 * or hands back exactly what may be stored, and what it hands back is CANONICAL,
 * because it captured the live request through the table's own resolvers. So this
 * file never parses a query string, never decides what a sort means, and never
 * has to know that `filter[role][values][]` is a thing.
 *
 * The label is validated HERE rather than in core, and that is ADR-0005 rather
 * than an omission: a view's name is ordinary user input with ordinary rules, and
 * the application is the sole validation authority for those. What core owns is
 * the part an application could not get right on its own.
 */
class SavedViewController extends Controller
{
    /**
     * Saving a view. An ordinary Inertia POST rather than a non-visit write, so
     * the redirect back re-renders the table with the new view already in its
     * list, which is why there is no second copy of that list to reconcile.
     */
    public function store(Request $request): RedirectResponse
    {
        $table = UserResource::getTable();
        $viewer = $request->user();

        $validated = $request->validate([
            'label' => [
                'required',
                'string',
                'max:60',
                // Two views with the same name are indistinguishable in the
                // picker, which is the reader-facing half of the same reason core
                // refuses two views sharing a KEY at construction.
                Rule::unique('saved_views', 'label')->where('table_key', 'members')->where('user_id', $viewer?->getKey()),
            ],
        ]);

        try {
            $captured = $table->validateSavedView($request);
        } catch (AuthorizationException $exception) {
            return $this->refuse($exception->getMessage());
        }

        SavedView::create([
            'table_key' => 'members',
            'user_id' => $viewer?->getKey(),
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

        $label = SavedView::query()->whereKey($view->key())->value('label') ?? $view->key();

        SavedView::query()->whereKey($view->key())->delete();

        Notification::make()
            ->title('View deleted')
            ->body(sprintf('"%s" is no longer in your views list.', $label))
            ->success()
            ->send();

        return back();
    }

    /**
     * A refusal is flashed like any other notification and the reader stays where
     * they were. 403 would be the answer on a non-visit write (ADR-0035 Part B's
     * `forbidden` kind); this is an ordinary visit, so it says so in the ordinary
     * place.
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
