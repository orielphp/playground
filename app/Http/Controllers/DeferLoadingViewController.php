<?php

namespace App\Http\Controllers;

use App\Models\SavedView;
use App\Pages\OrielDeferLoadingPage;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Oriel\Oriel\Notifications\Notification;

/**
 * Stores a saved view of the ADR-0099 demo's projects table.
 *
 * The members table's own store (SavedViewController) is keyed to that table;
 * this is the same shape against the demo's declaration, which exists so the
 * saved-view save, a full visit that re-keys the page, can be driven on a table
 * that defers its loading.
 */
class DeferLoadingViewController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $viewer = $request->user();

        $validated = $request->validate([
            'label' => [
                'required',
                'string',
                'max:60',
                Rule::unique('saved_views', 'label')
                    ->where('table_key', OrielDeferLoadingPage::VIEWS_TABLE_KEY)
                    ->where('user_id', $viewer?->getKey()),
            ],
        ]);

        try {
            $captured = OrielDeferLoadingPage::projectsTable()->validateSavedView($request);
        } catch (AuthorizationException $exception) {
            Notification::make()->title('Not allowed')->body($exception->getMessage())->danger()->send();

            return back();
        }

        SavedView::create([
            'table_key' => OrielDeferLoadingPage::VIEWS_TABLE_KEY,
            'user_id' => $viewer?->getKey(),
            'label' => $validated['label'],
            'parameters' => $captured['parameters'],
            'columns' => $captured['columns'] ?? null,
            'is_default' => false,
            'shared' => false,
        ]);

        Notification::make()->title('View saved')->success()->send();

        return back();
    }
}
