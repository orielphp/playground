<?php

use App\Models\SavedView;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

// The picker draws a delete control only for a view the server leaves deletable, so the marking on
// the wire is the server's half of "no delete control for another reader's shared view".

it('marks another reader\'s shared view undeletable and leaves the reader\'s own view deletable', function (): void {
    $owner = User::factory()->create(['name' => 'Olive Owner', 'role' => 'admin']);
    $other = User::factory()->create(['name' => 'Someone Else', 'role' => 'member']);
    $mine = SavedView::create(['table_key' => 'members', 'user_id' => $owner->id, 'label' => 'Mine', 'parameters' => [], 'is_default' => false, 'shared' => false]);
    $theirs = SavedView::create(['table_key' => 'members', 'user_id' => $other->id, 'label' => 'Theirs shared', 'parameters' => [], 'is_default' => false, 'shared' => true]);

    $this->actingAs($owner)
        ->get('/oriel-users')
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page) use ($mine, $theirs): void {
            $find = function (array $node) use (&$find): ?array {
                if (($node['type'] ?? null) === 'table') {
                    return $node['props'];
                }

                foreach ([$node['children'] ?? [], ...array_values($node['slots'] ?? [])] as $children) {
                    foreach ($children as $child) {
                        if (($found = $find($child)) !== null) {
                            return $found;
                        }
                    }
                }

                return null;
            };

            $items = collect($find($page->toArray()['props']['envelope']['schema'])['savedViews']['items'])->keyBy('key');

            expect($items[(string) $theirs->id]['undeletable'] ?? null)->toBeTrue()
                ->and($items[(string) $mine->id])->not->toHaveKey('undeletable');
        });
});
