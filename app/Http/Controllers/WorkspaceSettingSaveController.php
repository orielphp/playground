<?php

namespace App\Http\Controllers;

use App\Http\Requests\WorkspaceSettingFormRequest;
use App\Models\WorkspaceSetting;
use App\Pages\OrielWorkspaceSettingsPage;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Oriel\Oriel\Notifications\Notification;

/**
 * The non-navigating save handler and the ordinary submit beside it: both verbs run the same
 * pipeline and differ only in the answer.
 *
 * Core owns the boundary and the controller the write. `validateSave()` refuses on what a route
 * cannot be trusted to remember (who may write, which fields this form offers) and hands back what
 * may be persisted. Rules are the FormRequest's, and because a save's body is identical to a
 * submit's, one FormRequest validates both.
 *
 * The type-hinted FormRequest validates before the body runs, and validateSave() authorizes before
 * any attribute is touched, which is why the write is one call rather than a sequence a future
 * route could reorder.
 */
class WorkspaceSettingSaveController extends Controller
{
    /**
     * The non-navigating save. Answers `{state, oriel}` rather than a redirect,
     * because nothing navigated and a flashed notification would surface later on
     * an unrelated page.
     */
    public function __invoke(WorkspaceSettingFormRequest $request, WorkspaceSetting $workspaceSetting): JsonResponse
    {
        $form = OrielWorkspaceSettingsPage::form($workspaceSetting);

        try {
            $state = $form->validateSave($request, $workspaceSetting);
        } catch (AuthorizationException $exception) {
            // 403 rather than 422: the values were fine, the reader was not. The renderer
            // classifies this as `forbidden` and says so, where `fatal` would be silent.
            return response()->json([
                'message' => $exception->getMessage(),
                'oriel' => $this->bag(
                    Notification::make()
                        ->title('Not saved')
                        ->body($exception->getMessage())
                        ->danger(),
                ),
            ], 403);
        }

        $workspaceSetting->forceFill($state)->save();

        return response()->json([
            // The apply-button half: `updated_at` is the server's answer, which a consumer's
            // autosave reads back from its response. A value the reader sees change, so the round
            // trip is visible.
            'state' => ['saved_at' => $workspaceSetting->updated_at?->format('H:i:s')],
            'oriel' => $this->bag(
                Notification::make()->title('Workspace saved')->success(),
            ),
        ]);
    }

    /**
     * The ordinary submit, through the SAME boundary and the same FormRequest. It
     * is here to prove the two coexist: a form may carry a non-navigating save and
     * still submit normally, and the authorization check does not care which
     * transport asked.
     */
    public function store(WorkspaceSettingFormRequest $request, WorkspaceSetting $workspaceSetting): RedirectResponse
    {
        $form = OrielWorkspaceSettingsPage::form($workspaceSetting);
        $workspaceSetting->forceFill($form->validateSave($request, $workspaceSetting))->save();

        Notification::make()->title('Workspace saved')->success()->send();

        return back();
    }

    /**
     * @return array{notifications: list<array<string, mixed>>}
     */
    private function bag(Notification $notification): array
    {
        return ['notifications' => [$notification->toArray()]];
    }
}
