<?php

use App\Models\Project;
use App\Models\User;

it('draws the attach form\'s picker as a modal table select over the people table', function (): void {
    $project = Project::factory()->create(['name' => 'Apollo']);
    User::factory()->create(['name' => 'Grace Hopper', 'demo' => true]);

    $body = $this->get("/oriel-attach-picker/{$project->id}")->assertOk()->viewData('page');

    expect(json_encode($body['props']['envelope']))->toContain('select-action', 'recordId-table-select', '"withheld":"load"');
});
