<?php

namespace App\Http\Controllers;

use App\Models\SavedView;
use App\Pages\OrielColumnGroupsPage;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Oriel\Oriel\Notifications\Notification;

/**
 * Stores a saved view of the column groups demo, the same shape as SavedViewController against this
 * declaration. The boundary refuses a column order that would split a group with a validation
 * error, which this route does not catch, so it answers as the label's own validation does.
 */
class ColumnGroupViewController extends Controller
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
                    ->where('table_key', OrielColumnGroupsPage::VIEWS_TABLE_KEY)
                    ->where('user_id', $viewer?->getKey()),
            ],
        ]);

        try {
            $captured = OrielColumnGroupsPage::projectsTable()->validateSavedView($request);
        } catch (AuthorizationException $exception) {
            Notification::make()->title('Not allowed')->body($exception->getMessage())->danger()->send();

            return back();
        }

        SavedView::create([
            'table_key' => OrielColumnGroupsPage::VIEWS_TABLE_KEY,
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
