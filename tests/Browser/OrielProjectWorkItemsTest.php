<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Task;

// The nested resource over a project's tasks: its list names the parent and draws only the
// parent's rows, and create, edit and delete stay under the parent's URL.

function seedWorkItemParents(): Project
{
    $apollo = Project::factory()->create(['name' => 'Apollo']);
    $zephyr = Project::factory()->create(['name' => 'Zephyr']);

    foreach ([[$apollo, 'Calibrate sensors'], [$apollo, 'Draft the brief'], [$zephyr, 'Foreign work']] as [$project, $title]) {
        Task::factory()->create(['project_id' => $project->id, 'title' => $title, 'done' => false, 'due_date' => null]);
    }

    return $apollo;
}

foreach (['light' => 'inLightMode', 'dark' => 'inDarkMode'] as $label => $mode) {
    it("lists only the parent's work items under the parent's title, in {$label} mode", function () use ($mode) {
        $apollo = seedWorkItemParents();

        withoutMotion(visit("/oriel-projects/{$apollo->id}/work-items")->{$mode}())
            ->assertSee('Apollo')
            ->assertSee('Calibrate sensors')
            ->assertSee('Draft the brief')
            ->assertDontSee('Foreign work')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    });

    it("passes axe on the create and edit screens in {$label} mode", function () use ($mode) {
        $apollo = seedWorkItemParents();
        $task = Task::where('title', 'Calibrate sensors')->firstOrFail();

        withoutMotion(visit("/oriel-projects/{$apollo->id}/work-items/create")->{$mode}())
            ->assertSee('Apollo')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();

        withoutMotion(visit("/oriel-projects/{$apollo->id}/work-items/{$task->id}/edit")->{$mode}())
            ->assertValue('[placeholder="What needs doing"]', 'Calibrate sensors')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    });
}

it('creates a work item under the parent and toasts Created', function () {
    $apollo = seedWorkItemParents();

    withoutMotion(visit("/oriel-projects/{$apollo->id}/work-items")->inLightMode())
        ->click('text=New work item')
        ->assertPathIs("/oriel-projects/{$apollo->id}/work-items/create")
        ->fill('[placeholder="What needs doing"]', 'Order thrusters')
        ->submit()
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('Created')
        ->assertNoJavaScriptErrors();

    expect(Task::where('title', 'Order thrusters')->value('project_id'))->toBe($apollo->id);

    visit("/oriel-projects/{$apollo->id}/work-items")->inLightMode()
        ->assertSee('Order thrusters')
        ->assertDontSee('Foreign work')
        ->assertNoAccessibilityIssues();
});

it('renames a work item from its edit page and toasts Saved', function () {
    $apollo = seedWorkItemParents();
    $task = Task::where('title', 'Calibrate sensors')->firstOrFail();

    withoutMotion(visit("/oriel-projects/{$apollo->id}/work-items/{$task->id}/edit")->inLightMode())
        ->fill('[placeholder="What needs doing"]', 'Calibrate lasers')
        ->submit()
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('Saved')
        ->assertSee('Calibrate lasers')
        ->assertNoJavaScriptErrors();

    expect($task->fresh()->title)->toBe('Calibrate lasers');
});

it('deletes a work item through the confirmation dialog and toasts Deleted', function () {
    $apollo = seedWorkItemParents();
    $task = Task::where('title', 'Calibrate sensors')->firstOrFail();

    withoutMotion(visit("/oriel-projects/{$apollo->id}/work-items")->inLightMode())
        ->click('[data-slot="table-body"] tr:first-child >> text=Delete')
        ->assertSee('Are you sure?')
        ->click('[data-slot="alert-dialog-action"]')
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('Deleted')
        ->assertDontSee('Calibrate sensors')
        ->assertSee('Draft the brief')
        ->assertNoJavaScriptErrors();

    expect(Task::find($task->id))->toBeNull()->and(Task::where('title', 'Foreign work')->exists())->toBeTrue();
});
