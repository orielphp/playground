<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateProjectTasksRequest;
use App\Pages\OrielLockedTasksPage;
use App\Pages\OrielRelationshipPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

class OrielRelationshipController extends Controller
{
    /**
     * The application's half of a relationship repeater save. The FormRequest validates the shape,
     * the repeater's boundary validates the claims, and this controller writes: the package says
     * whether a claim is legitimate, and only the app decides what to do about it.
     *
     * The parent is resolved before any body is read, so a task of another project is refused
     * because the relation validated against is built from this project.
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
     * The locked page's save: the same boundary, whose flags now refuse a request that adds or
     * drops a task, so what reaches saveRelationship() is a reorder or an edit.
     */
    public function storeLocked(UpdateProjectTasksRequest $request): RedirectResponse
    {
        $repeater = OrielLockedTasksPage::repeater();
        $project = OrielRelationshipPage::project();

        $repeater->saveRelationship($project, $repeater->validateRelationship($request, $project));

        Notification::make()->title('Order saved')->success()->send();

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
