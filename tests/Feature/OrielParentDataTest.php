<?php

use App\Models\Project;
use Oriel\Oriel\Actions\MountedAction;

// The demo's handlers read the parent's raw state, which is whatever the reader's client posted.
it('suggests a code from a parent title that is not a string, rather than failing', function (): void {
    Project::factory()->create(['name' => 'Renderer audit']);

    $this->from('/oriel-parent-data')
        ->post('/oriel-parent-data/code', [
            'prefix' => 'QRR',
            MountedAction::REQUEST_KEY => [['key' => 'plan-task', 'state' => ['title' => ['deep' => ['x' => 1]]]]],
        ])
        ->assertRedirect('/oriel-parent-data');
});

it('refuses a draft with no parent open', function (): void {
    $this->post('/oriel-parent-data/draft', [])->assertStatus(409);
});
