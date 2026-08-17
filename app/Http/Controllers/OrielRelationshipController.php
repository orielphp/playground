<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateProjectTasksRequest;
use App\Pages\OrielRelationshipPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

class OrielRelationshipController extends Controller
{
    /**
     * The application's half of ADR-0067, and it is the whole recipe.
     *
     * Oriel owns no submit, so nothing here is magic: the FormRequest validates
     * the shape, the repeater's own boundary validates the CLAIMS, and this
     * controller performs the write. That split is the ADR-0055
     * validateReorder()/applyReorder() shape, and the reason is the same — the
     * package can say whether a claim is legitimate, and only the app can decide
     * what to do about it.
     *
     * THE PARENT IS RESOLVED BEFORE ANY BODY IS READ, which is the ADR-0037
     * precedent: a task belonging to another project is refused because the
     * relation this validates against is built from THIS project, so the
     * cross-parent case never becomes a question about the request at all.
     */
    public function store(UpdateProjectTasksRequest $request): RedirectResponse
    {
        $project = OrielRelationshipPage::project();
        $repeater = self::repeater();

        try {
            $rows = $repeater->validateRelationship($request, $project);
        } catch (ValidationException $exception) {
            Notification::make()
                ->title('Those tasks could not be saved')
                ->body('One of the rows claims a task this project does not have.')
                ->danger()
                ->send();

            throw $exception;
        }

        $repeater->saveRelationship($project, $rows);

        Notification::make()
            ->title('Tasks saved')
            ->body('Rows were created, updated, removed and ordered in one pass.')
            ->success()
            ->send();

        return back();
    }

    /**
     * The same declaration the page renders, because the boundary reads
     * `relationship()` and `orderColumn()` off the field: a controller that
     * built a different one would validate against a different relation than
     * the reader was editing.
     */
    private static function repeater(): Repeater
    {
        return Repeater::make('tasks')
            ->schema([TextInput::make('title')->label('Title')->required()])
            ->relationship('tasks')
            ->orderColumn('position');
    }
}
