<?php

use App\Models\Project;
use Oriel\Oriel\Testing\CallsActions;

uses(CallsActions::class);

// A modal table select inside an action's modal: the call route takes the chosen key.
it('runs the assign action with the project the picker chose', function () {
    $project = Project::factory()->create();

    $this->callAction('/oriel-table-select', 'assign-project', ['assigned_project_id' => $project->id])->assertSessionHasNoErrors();
});
