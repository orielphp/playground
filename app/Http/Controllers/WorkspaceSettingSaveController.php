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
 * The ADR-0068 non-navigating save handler, and its ordinary submit beside it, so
 * the one thing the demo is for is visible in one file: BOTH VERBS RUN THE SAME
 * PIPELINE and differ only in what they answer with.
 *
 * The division of labour is ADR-0055/0067's, unchanged: core owns the boundary and
 * the application's controller owns the write. `validateSave()` refuses on the two
 * things the application cannot be trusted to remember on every route (who may
 * write, and which fields this form actually offers), and hands back exactly what
 * may be persisted. Rules are not its job: ADR-0005 makes the FormRequest the sole
 * validation authority, and because D1 made the save's body identical to a
 * submit's, ONE FormRequest validates both paths and the two cannot drift.
 *
 * Order matters and is core's rather than this file's. A FormRequest type hint
 * validates before the method body runs, so validation happens first; the
 * authorization check inside validateSave() then runs before a single attribute is
 * touched. That is why the write is expressed as one call rather than as a
 * hand-rolled sequence a future route could get out of order.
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
            // 403 rather than 422: the values were fine, the reader was not. The
            // renderer classifies this as `forbidden` and says so, where a `fatal`
            // would have been silent (ADR-0035 Part B amendment).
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
            // The apply-button half: `updated_at` is the server's answer, not the
            // client's, which is exactly what the consumer's entry-form autosave reads back
            // out of its own response. It is a value the reader can see change, so
            // the round trip is visible rather than inferred.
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
