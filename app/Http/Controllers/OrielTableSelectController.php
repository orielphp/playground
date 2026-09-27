<?php

namespace App\Http\Controllers;

use App\Http\Requests\TableSelectProjectRequest;
use App\Http\Requests\TableSelectTaskRequest;
use App\Pages\OrielTableSelectPage;
use Illuminate\Http\RedirectResponse;
use Oriel\Oriel\Notifications\Notification;

class OrielTableSelectController extends Controller
{
    public function store(TableSelectTaskRequest $request): RedirectResponse
    {
        $task = OrielTableSelectPage::task();
        $form = OrielTableSelectPage::form($task);

        /** @var array<string, mixed> $data */
        $data = $request->validated();

        $task->update($form->withoutRelationships($data));
        $form->saveRelationships($task, $data);

        Notification::make()
            ->title('Task saved')
            ->body(sprintf('It now belongs to %s.', $task->refresh()->project->name))
            ->success()
            ->send();

        return back();
    }

    public function storeProject(TableSelectProjectRequest $request): RedirectResponse
    {
        $project = OrielTableSelectPage::project();
        $form = OrielTableSelectPage::projectForm($project);

        /** @var array<string, mixed> $data */
        $data = $request->validated();

        $project->update($form->withoutRelationships($data));
        $form->saveRelationships($project, $data);

        Notification::make()
            ->title('Project saved')
            ->body(sprintf('%d collaborators and %d labels.', $project->collaborators()->count(), $project->labels()->count()))
            ->success()
            ->send();

        return back();
    }
}
