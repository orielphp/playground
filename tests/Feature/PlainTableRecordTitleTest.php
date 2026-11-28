<?php

use App\Models\Project;

// A plain table with a record url names each row's link by its record's title (v5's
// recordTitleAttribute() and recordTitle()), so a link over a blank cell names its own record.

it('names each project row of the responsive tables by its project', function (string $url) {
    Project::factory()->create(['name' => 'Apollo']);
    Project::factory()->create(['name' => 'Gemini']);

    $rows = findFirstNodeOfType(shopProps($url)['envelope']['schema'], 'table')['props']['rows'];

    expect(array_column($rows, '_label'))->toEqualCanonicalizing(['Apollo', 'Gemini']);
})->with(['/oriel-responsive', '/oriel-responsive-cards']);
