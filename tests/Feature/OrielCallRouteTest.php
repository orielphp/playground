<?php

use App\Models\Project;
use Oriel\Oriel\Page;

// The fixture page app/Pages/OrielCallRoutePage.php, as the server draws and answers it. What the
// browser alone proves about it is tests/Browser/OrielCallRouteTest.php.

/** @return array<string, mixed> */
function callRouteTable(): array
{
    return findFirstNodeOfType(shopProps('/oriel-call-route')['envelope']['schema'], 'table')['props'];
}

it('disables Lock with its refusal as the tooltip on the locked row alone, and points each row\'s Pin at its own url', function () {
    $locked = Project::factory()->create(['name' => 'Locked']);
    $open = Project::factory()->create(['name' => 'Open']);

    $rows = collect(callRouteTable()['rows'])->keyBy('_key');

    expect($rows[(string) $locked->id]['_actionProps']['lock'] ?? null)->toBe(['disabled' => true, 'tooltip' => 'A locked project stays as it is'])
        ->and($rows[(string) $open->id]['_actionProps'])->not->toHaveKey('lock')
        ->and($rows[(string) $locked->id]['_actionProps']['pin']['action'] ?? null)->toBe("/oriel-call-route/pin/{$locked->id}")
        ->and($rows[(string) $open->id]['_actionProps']['pin']['action'] ?? null)->toBe("/oriel-call-route/pin/{$open->id}");

    $this->from('/oriel-call-route')->post("/oriel-call-route/pin/{$open->id}")->assertRedirect('/oriel-call-route');

    expect($open->fresh()->status)->toBe('pinned')
        ->and($locked->fresh()->status)->not->toBe('pinned');
});

it('deletes the rows the bulk delete may and says how many of the selection it deleted', function () {
    $kept = Project::factory()->create(['name' => 'Kept']);
    $gone = Project::factory()->create(['name' => 'Gone']);

    $this->from('/oriel-call-route')->post('/oriel-call-route/'.Page::CALL_SEGMENT.'/deleteBulk?bulk=1', ['mode' => 'explicit', 'records' => [(string) $kept->id, (string) $gone->id]])
        ->assertRedirect('/oriel-call-route')
        ->assertSessionHas('oriel::notifications', fn (array $n): bool => count($n) === 1 && $n[0]['title'] === 'Deleted 1 of 2' && $n[0]['status'] === 'warning');

    expect(Project::query()->find($kept->id))->not->toBeNull()
        ->and(Project::query()->find($gone->id))->toBeNull();
});

it('keeps the purge from running on a selection holding the halted project', function () {
    $halted = Project::factory()->create(['name' => 'Halted', 'status' => 'active']);
    $other = Project::factory()->create(['name' => 'Other', 'status' => 'active']);

    $this->from('/oriel-call-route')->post('/oriel-call-route/'.Page::CALL_SEGMENT.'/purge?bulk=1', ['mode' => 'explicit', 'records' => [(string) $halted->id, (string) $other->id]])
        ->assertRedirect('/oriel-call-route')
        ->assertSessionHas('oriel::notifications', fn (array $n): bool => $n[0]['title'] === 'A halted project cannot be purged');

    expect($other->fresh()->status)->toBe('active');

    $this->from('/oriel-call-route')->post('/oriel-call-route/'.Page::CALL_SEGMENT.'/purge?bulk=1', ['mode' => 'explicit', 'records' => [(string) $other->id]])->assertRedirect();

    expect($other->fresh()->status)->toBe('purged');
});
