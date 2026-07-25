<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Effects\Effect;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

class OrielActionsController extends Controller
{
    public function notify(Request $request): RedirectResponse
    {
        Notification::make()
            ->title('Test notification sent')
            ->body('This is a demo notification raised by an action.')
            ->success()
            ->send();

        return back();
    }

    public function info(Request $request): RedirectResponse
    {
        Notification::make()
            ->title('Heads up')
            ->body('This is an informational notification raised by a success-colored action.')
            ->info()
            ->send();

        return back();
    }

    public function reset(Request $request): RedirectResponse
    {
        // A demo action: there are no real records to clear, so this only
        // proves the confirm to POST to flash to redirect round trip.
        Notification::make()
            ->title('Demo data reset')
            ->body('The demo records have been restored to their defaults.')
            ->warning()
            ->send();

        return back();
    }

    /**
     * ADR-0035 N6: a notification carrying actions. One url action and one
     * confirming action, deliberately, because between them they prove the whole
     * reused machinery: an in-toast button is a real Action node rendered by the
     * same OrielAction a page renders, so navigation, the hoisted confirmation
     * dialog, the danger colour, and the Inertia dispatch all arrive with no
     * toast-specific code. Persistent, because a toast holding a decision has no
     * business timing out while the reader is reading it.
     */
    public function notifyWithActions(): RedirectResponse
    {
        Notification::make()
            ->title('Project archived')
            ->body('It has left the active list.')
            ->warning()
            ->persistent()
            ->actions([
                Action::make('View projects')->url(route('projects.index', absolute: false)),
                Action::make('Undo')
                    ->action(route('oriel-actions.notify', absolute: false))
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Undo the archive?')
                    ->modalDescription('The project returns to the active list.')
                    ->modalSubmitActionLabel('Undo it')
                    ->modalCancelActionLabel('Leave it archived'),
            ])
            ->send();

        return back();
    }

    /**
     * A persistent notification with an explicit icon and icon colour (ADR-0035
     * N1a/N1c): it stays until dismissed, and the icon comes from the renderer's
     * curated registry rather than the status glyph.
     */
    public function notifyPersistent(): RedirectResponse
    {
        Notification::make()
            ->title('Import still running')
            ->body('This stays until you dismiss it.')
            ->icon('circle-alert')
            ->iconColor('info')
            ->persistent()
            ->send();

        return back();
    }

    /**
     * The predictable-id demo (ADR-0035 N1b). Two sends under ONE id in one
     * request: the second replaces the first in place rather than stacking a
     * second toast, which is what makes a chosen id worth reaching for. The old
     * behaviour dropped the second payload silently.
     */
    public function notifyReplace(): RedirectResponse
    {
        Notification::make('import-progress')->title('Import: 1 of 2 files')->info()->send();
        Notification::make('import-progress')->title('Import: 2 of 2 files done')->success()->send();

        return back();
    }

    /**
     * The first modal in the chain (ADR-0018 D6 demo). It is authored with the
     * same vocabulary as a clicked modal action and handed to Effect::openModal,
     * so it carries its field defaults inline and fetches no prefill.
     */
    private function chainStepOne(): Action
    {
        return Action::make('Step one')
            ->action(route('oriel-actions.chain.one', absolute: false))
            ->modalHeading('Step 1 of 3')
            ->modalDescription('Name the project, then continue to the next step.')
            ->modalSubmitActionLabel('Continue')
            ->schema([
                TextInput::make('project')->label('Project name')->required(),
            ]);
    }

    /**
     * The second modal, presented by the open-modal effect the first step flashes.
     */
    private function chainStepTwo(): Action
    {
        return Action::make('Step two')
            ->action(route('oriel-actions.chain.two', absolute: false))
            ->modalHeading('Step 2 of 3')
            ->modalDescription('Confirm, then continue to the final step.')
            ->modalSubmitActionLabel('Continue')
            ->schema([
                TextInput::make('confirmation')->label('Type anything to confirm')->required(),
            ]);
    }

    /**
     * The third and final modal, presented by the open-modal effect the second step flashes.
     */
    private function chainStepThree(): Action
    {
        return Action::make('Step three')
            ->action(route('oriel-actions.chain.three', absolute: false))
            ->modalHeading('Step 3 of 3')
            ->modalDescription('Confirm to finish the three-step setup.')
            ->modalSubmitActionLabel('Finish')
            ->schema([
                TextInput::make('acknowledgement')->label('Type anything to finish')->required(),
            ]);
    }

    /**
     * Opens the first modal of the chain through an effect, so the whole chain is
     * driven server-side from one plain trigger.
     */
    public function chainStart(): RedirectResponse
    {
        Effect::openModal($this->chainStepOne())->send();

        return back();
    }

    /**
     * Step one's submit. On a valid submit it flashes an open-modal effect
     * carrying the second step; the client closes step one on success by default
     * (ADR-0018 amendment A1), so the flashed open nets one modal, step two, with
     * no further click and no closeModal effect. A validation failure fires
     * onError, keeping step one open with its errors.
     */
    public function chainOne(Request $request): RedirectResponse
    {
        $request->validate(['project' => ['required', 'string', 'min:2']]);

        Effect::openModal($this->chainStepTwo())->send();

        return back();
    }

    /**
     * Step two's submit. It flashes an open-modal effect carrying the third step;
     * the client closes step two on success, so step three presents with no
     * further click, proving the chain has no fixed depth (ADR-0018 amendment A1).
     */
    public function chainTwo(Request $request): RedirectResponse
    {
        $request->validate(['confirmation' => ['required', 'string']]);

        Effect::openModal($this->chainStepThree())->send();

        return back();
    }

    /**
     * Step three's submit. It flashes a success notification and redirects back;
     * the client closes the final modal on success (ADR-0018 amendment A1),
     * ending the chain with no closeModal effect.
     */
    public function chainThree(Request $request): RedirectResponse
    {
        $request->validate(['acknowledgement' => ['required', 'string']]);

        Notification::make()
            ->title('Setup complete')
            ->body('The three-step modal chain finished.')
            ->success()
            ->send();

        return back();
    }
}
