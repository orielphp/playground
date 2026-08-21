<?php

use App\Models\SavedView;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

// ADR-0069: the saved views wire, the capture, the drift contract's surface, and
// the authorization boundary. The browser layer covers the picker's interaction
// and the visual pass; this layer covers what the server decides.

/**
 * The table node's props, found by walking the envelope rather than by indexing a
 * position that a later layout change would silently move.
 *
 * @return array<string, mixed>
 */
function savedViewsTableProps(AssertableInertia $page): array
{
    $found = null;

    $walk = function (array $node) use (&$walk, &$found): void {
        if (($node['type'] ?? null) === 'table') {
            $found = $node['props'] ?? [];

            return;
        }

        foreach ($node['children'] ?? [] as $child) {
            $walk($child);
        }

        foreach ($node['slots'] ?? [] as $slot) {
            foreach ($slot as $child) {
                $walk($child);
            }
        }
    };

    $walk($page->toArray()['props']['envelope']['schema']);

    expect($found)->not->toBeNull();

    return $found ?? [];
}

/**
 * @return array{owner: User, other: User}
 */
function savedViewFixture(): array
{
    $owner = User::factory()->create(['name' => 'Olive Owner', 'role' => 'admin']);
    $other = User::factory()->create(['name' => 'Someone Else', 'role' => 'member']);

    return ['owner' => $owner, 'other' => $other];
}

function makeSavedView(User $owner, array $overrides = []): SavedView
{
    return SavedView::create([
        'table_key' => 'members',
        'user_id' => $owner->id,
        'label' => 'Admins first',
        'parameters' => ['sort' => '-name'],
        'is_default' => false,
        'shared' => false,
        ...$overrides,
    ]);
}

// ---- The wire ----

it('renders the picker with the app-owned endpoints and no stored parameters', function (): void {
    ['owner' => $owner] = savedViewFixture();
    makeSavedView($owner);

    $this->actingAs($owner)
        ->get('/oriel-users')
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page): void {
            $json = json_encode($page->toArray()['props']['envelope']);

            expect($json)->toContain('"savedViews":{"items":[{"key":"1","label":"Admins first"}]')
                ->and($json)->toContain('"save":{"url":"\/saved-views"}')
                ->and($json)->toContain('"delete":{"url":"\/saved-views\/{key}"}')
                // THE STORED PARAMETERS NEVER REACH THE CLIENT: a view is applied
                // as ?view=<key> and the server expands it, so no parameter
                // string is ever handed to the renderer to navigate on. Asserted
                // structurally rather than by substring, because a value like
                // "-role" is also a fragment of the bulk-change-role URL and a
                // substring check would have passed for the wrong reason.
                ->and($json)->not->toContain('"parameters"');

            $item = savedViewsTableProps($page)['savedViews']['items'][0];

            expect(array_keys($item))->toBe(['key', 'label']);
        });
});

it('shows a reader their own views plus everything shared, and nobody else private ones', function (): void {
    ['owner' => $owner, 'other' => $other] = savedViewFixture();
    makeSavedView($owner, ['label' => 'Mine']);
    makeSavedView($other, ['label' => 'Theirs private']);
    makeSavedView($other, ['label' => 'Theirs shared', 'shared' => true]);

    $this->actingAs($owner)
        ->get('/oriel-users')
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page): void {
            $json = json_encode($page->toArray()['props']['envelope']);

            expect($json)->toContain('Mine')
                ->and($json)->toContain('Theirs shared')
                ->and($json)->not->toContain('Theirs private');
        });
});

// ---- Applying a view: the server expands it ----

it('expands an applied view into the table state', function (): void {
    ['owner' => $owner] = savedViewFixture();
    $view = makeSavedView($owner, ['parameters' => ['sort' => 'name']]);

    $this->actingAs($owner)
        ->get("/oriel-users?view={$view->id}")
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page) use ($view): void {
            $json = json_encode($page->toArray()['props']['envelope']);

            expect($json)->toContain('"sort":{"column":"name","direction":"asc"}')
                ->and($json)->toContain('"active":"'.$view->id.'"');
        });
});

it('lets the reader override one family and reports the view as modified', function (): void {
    ['owner' => $owner] = savedViewFixture();
    $view = makeSavedView($owner, ['parameters' => ['sort' => 'name', 'per_page' => '25']]);

    $this->actingAs($owner)
        ->get("/oriel-users?view={$view->id}&sort=-name")
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page): void {
            $json = json_encode($page->toArray()['props']['envelope']);

            // Seeding, not overriding: the reader's sort won and the view's page
            // size stayed.
            expect($json)->toContain('"sort":{"column":"name","direction":"desc"}')
                ->and($json)->toContain('"perPage":25')
                ->and($json)->toContain('"modified":true');
        });
});

it('applies the default view on arrival, which is what ships instead of session persistence', function (): void {
    ['owner' => $owner] = savedViewFixture();
    $view = makeSavedView($owner, ['label' => 'Members only', 'parameters' => ['sort' => 'name'], 'is_default' => true]);

    $this->actingAs($owner)
        ->get('/oriel-users')
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page) use ($view): void {
            $json = json_encode($page->toArray()['props']['envelope']);

            expect($json)->toContain('"active":"'.$view->id.'"')
                ->and($json)->toContain('"sort":{"column":"name","direction":"asc"}');
        });
});

// ---- D2: the drift contract's surface ----

it('surfaces a stored sort naming a column this table does not have', function (): void {
    ['owner' => $owner] = savedViewFixture();
    $view = makeSavedView($owner, ['label' => 'Legacy scoring', 'parameters' => ['sort' => '-score']]);

    $this->actingAs($owner)
        ->get("/oriel-users?view={$view->id}")
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page): void {
            $json = json_encode($page->toArray()['props']['envelope']);

            expect($json)->toContain('"unresolved":["sort"]');
        });
});

it('stays quiet when the applied view resolves cleanly', function (): void {
    // The positive control for the surfacing above: without it, "the notice
    // appeared" would pass just as happily on a notice that always appears.
    ['owner' => $owner] = savedViewFixture();
    $view = makeSavedView($owner, ['parameters' => ['sort' => 'name']]);

    $this->actingAs($owner)
        ->get("/oriel-users?view={$view->id}")
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page): void {
            expect(json_encode($page->toArray()['props']['envelope']))->not->toContain('unresolved');
        });
});

it('reports a view key that names nothing, without falling back to the default', function (): void {
    ['owner' => $owner] = savedViewFixture();
    makeSavedView($owner, ['label' => 'The default', 'parameters' => ['sort' => 'name'], 'is_default' => true]);

    $this->actingAs($owner)
        ->get('/oriel-users?view=9999')
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page): void {
            $json = json_encode($page->toArray()['props']['envelope']);

            expect($json)->toContain('"unknown":"9999"')
                ->and($json)->not->toContain('"active"');
        });
});

// ---- The capture ----

it('captures the resolved state, and cannot store what the dialect refuses', function (): void {
    ['owner' => $owner] = savedViewFixture();

    $this->actingAs($owner)
        ->post('/saved-views?sort=-name&search=Olive&per_page=25&filter[role][values][]=admin', ['label' => 'Captured'])
        ->assertRedirect();

    $stored = SavedView::query()->where('label', 'Captured')->firstOrFail();

    expect($stored->parameters['sort'])->toBe('-name')
        ->and($stored->parameters['search'])->toBe('Olive')
        ->and($stored->parameters['per_page'])->toBe('25')
        ->and($stored->parameters['filter'])->toBe(['role' => ['values' => ['admin']]])
        ->and($stored->columns)->toBeNull();

    // The refusals, on their own request so nothing depends on how PHP parses a
    // duplicated parameter: a dead key cannot be STORED in the first place, which
    // is why drift can only ever come from a LATER schema change.
    $this->actingAs($owner)
        ->post('/saved-views?sort=-secret_salary&filter[nobody][values][]=x&per_page=999', ['label' => 'Refused'])
        ->assertRedirect();

    $refused = SavedView::query()->where('label', 'Refused')->firstOrFail();

    expect($refused->parameters)->not->toHaveKey('filter')
        // The refused sort did not vanish, it FELL BACK to the table's declared
        // default and the capture pinned that, which is the documented behaviour:
        // a capture stores the RESOLVED state, so a view records the order it was
        // actually showing rather than the parameter the reader's URL carried.
        ->and($refused->parameters['sort'])->toBe('-created_at')
        // per_page always captures, but CLAMPED to a declared option.
        ->and($refused->parameters['per_page'])->toBe('10');
});

it('stores the reader column state only when they sent it, bounded to declared columns', function (): void {
    ['owner' => $owner] = savedViewFixture();

    $this->actingAs($owner)
        ->post('/saved-views', [
            'label' => 'With columns',
            'columns' => ['order' => ['name', 'ghost', 'email'], 'hidden' => ['ghost', 'role']],
        ])
        ->assertRedirect();

    // `ghost` names no column, so it is DROPPED rather than refusing the save: a
    // reader's stored chrome may legitimately predate a column being renamed.
    expect(SavedView::query()->where('label', 'With columns')->firstOrFail()->columns)->toBe([
        'order' => ['name', 'email'],
        'hidden' => ['role'],
    ]);
});

it('refuses two of the reader own views sharing a name', function (): void {
    ['owner' => $owner] = savedViewFixture();
    makeSavedView($owner, ['label' => 'Duplicate']);

    $this->actingAs($owner)
        ->post('/saved-views', ['label' => 'Duplicate'])
        ->assertSessionHasErrors('label');
});

// ---- D3 authorization, on the ADR-0068 pattern ----

it('refuses a save from a signed-out reader, because the closure answers null', function (): void {
    savedViewFixture();

    $this->post('/saved-views', ['label' => 'Anonymous'])->assertRedirect();

    expect(SavedView::query()->where('label', 'Anonymous')->exists())->toBeFalse();
});

it('deletes a view its owner owns', function (): void {
    ['owner' => $owner] = savedViewFixture();
    $view = makeSavedView($owner);

    $this->actingAs($owner)->delete("/saved-views/{$view->id}")->assertRedirect();

    expect(SavedView::query()->whereKey($view->id)->exists())->toBeFalse();
});

it('refuses to delete a SHARED view another reader owns', function (): void {
    // The positive control is the test above: without it, this refusal would pass
    // just as happily on a delete route that never worked at all.
    ['owner' => $owner, 'other' => $other] = savedViewFixture();
    $view = makeSavedView($other, ['label' => 'Theirs shared', 'shared' => true]);

    $this->actingAs($owner)->delete("/saved-views/{$view->id}")->assertRedirect();

    expect(SavedView::query()->whereKey($view->id)->exists())->toBeTrue();
});

it('refuses to delete a view this table never served', function (): void {
    ['owner' => $owner] = savedViewFixture();
    $foreign = makeSavedView($owner, ['label' => 'Another table', 'table_key' => 'projects']);

    $this->actingAs($owner)->delete("/saved-views/{$foreign->id}")->assertRedirect();

    expect(SavedView::query()->whereKey($foreign->id)->exists())->toBeTrue();
});

// ---- The ADR-0022 ride-along survives a view ----

it('resolves a bulk action riding ?view= against the view own matching set', function (): void {
    ['owner' => $owner] = savedViewFixture();
    User::factory()->count(3)->create(['role' => 'member']);
    $view = makeSavedView($owner, [
        'label' => 'Admins',
        'parameters' => ['filter' => ['role' => ['values' => ['admin']]]],
    ]);

    // Render equals resolution: the expansion sits at the single state read, so a
    // bulk action carrying only the view's NAME resolves the same set the reader
    // was looking at. The demo handler deliberately writes nothing, so the
    // resolved COUNT it reports is the observable, exactly as the ADR-0022 pins
    // beside it assert it.
    $this->actingAs($owner)
        ->post("/oriel-users/bulk-deactivate?view={$view->id}", ['mode' => 'all', 'deselected' => []])
        ->assertRedirect()
        ->assertSessionHas('oriel::notifications', function (array $notifications): bool {
            return str_contains($notifications[array_key_last($notifications)]['title'], '1 users deactivated');
        });

    // The positive control: without the view, the same mode=all resolves every
    // row, so the count above is the view's filter rather than a coincidence.
    $this->actingAs($owner)
        ->post('/oriel-users/bulk-deactivate', ['mode' => 'all', 'deselected' => []])
        ->assertRedirect()
        ->assertSessionHas('oriel::notifications', function (array $notifications): bool {
            // The LAST one: flashed notifications accumulate across the two
            // requests this test makes, so index 0 is still the first call's.
            return str_contains($notifications[array_key_last($notifications)]['title'], '5 users deactivated');
        });
});
