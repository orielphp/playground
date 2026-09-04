<?php

declare(strict_types=1);

use App\Models\Project;

/**
 * ADR-0075 layer 4: record-to-record navigation inside the table's filtered,
 * ordered set.
 *
 * Rule 9 governs most of this file. The behaviour under test is what the CLIENT
 * asks for — which record the row link carries the set to, and which record Next
 * actually visits — so the assertions read the URL the browser requested, not
 * only the text the server happened to render. A server that derived neighbours
 * from the UNFILTERED query would paint an identical-looking pair of buttons and
 * land the reader somewhere else, which is exactly the mutation named for this
 * record.
 *
 * The names interleave the two statuses on purpose. By name order the set is
 * Alpha(active), Bravo(archived-by-`planned`), Charlie(active), Delta(planned),
 * Echo(active), so filtering to `active` leaves an EXCLUDED record sitting
 * between two included ones. Next from Alpha must reach Charlie.
 */
function seedInterleavedProjects(): void
{
    foreach ([
        ['name' => 'Alpha survey', 'status' => 'active'],
        ['name' => 'Bravo audit', 'status' => 'planned'],
        ['name' => 'Charlie rollout', 'status' => 'active'],
        ['name' => 'Delta migration', 'status' => 'planned'],
        ['name' => 'Echo rewrite', 'status' => 'active'],
    ] as $row) {
        Project::factory()->create($row + ['due_date' => '2026-09-15', 'tags' => ['nav']]);
    }
}

function navProjectId(string $name): int
{
    return (int) Project::where('name', $name)->sole()->getKey();
}

/** The table's own logical query string for the active-only, name-sorted set. */
function navActiveSetQuery(): string
{
    return 'sort=name&filter[status][value]=active';
}

it('carries the table\'s own state on a row link so the record page can resolve the set', function () {
    seedInterleavedProjects();

    // The CLIENT-side half of rule 9: the anchor the reader clicks has to carry
    // the set, or the record page has nothing to resolve. Read off the href
    // rather than off the resulting page, because a record page renders the same
    // form either way.
    $href = visit('/oriel-projects?'.navActiveSetQuery())
        ->inLightMode()
        ->script('document.querySelector(\'[data-slot="table-body"] tr:first-child a[href*="/oriel-projects/"]\')?.getAttribute("href") ?? ""');

    expect($href)->toContain('sort=name')
        ->and($href)->toContain('filter%5Bstatus%5D%5Bvalue%5D=active');
});

it('navigates to the next record IN the filtered set and skips the excluded neighbour', function () {
    seedInterleavedProjects();

    $alpha = navProjectId('Alpha survey');
    $bravo = navProjectId('Bravo audit');
    $charlie = navProjectId('Charlie rollout');

    $page = visit("/oriel-projects/{$alpha}/edit?".navActiveSetQuery())->inLightMode();

    $page->assertValue('[placeholder="Project name"]', 'Alpha survey')
        // The reader is first of three, not first of five: the position readout
        // is itself an assertion that the set is the filtered one.
        ->assertSee('1 of 3');

    $page->click('[data-record-nav="next"]')
        // Charlie, NOT Bravo. Bravo is the name-adjacent record the filter
        // excludes, and this is the assertion the D4 mutation turns red.
        ->assertPathIs("/oriel-projects/{$charlie}/edit")
        ->assertPathIsNot("/oriel-projects/{$bravo}/edit")
        ->assertValue('[placeholder="Project name"]', 'Charlie rollout')
        ->assertSee('2 of 3');
});

it('reaches the excluded record when the filter is not applied, which is the positive control', function () {
    seedInterleavedProjects();

    $alpha = navProjectId('Alpha survey');
    $bravo = navProjectId('Bravo audit');

    // Same table, same sort, no filter. Next now DOES reach Bravo, so the skip
    // asserted above is the filter doing its job rather than the ordering.
    visit("/oriel-projects/{$alpha}/edit?sort=name")
        ->inLightMode()
        ->assertSee('1 of 5')
        ->click('[data-record-nav="next"]')
        ->assertPathIs("/oriel-projects/{$bravo}/edit")
        ->assertValue('[placeholder="Project name"]', 'Bravo audit');
});

it('disables the unreachable side at each edge rather than wrapping', function () {
    seedInterleavedProjects();

    $first = navProjectId('Alpha survey');
    $last = navProjectId('Echo rewrite');

    $firstPage = visit("/oriel-projects/{$first}/edit?".navActiveSetQuery())->inLightMode();

    // An edge is a real disabled <button>, not an anchor: the consumer this
    // capability comes from wraps at both ends, and Oriel deliberately does not,
    // because the position readout beside these controls would contradict it.
    expect($firstPage->script('document.querySelector(\'[data-record-nav="previous"]\').tagName'))->toBe('BUTTON');
    expect($firstPage->script('document.querySelector(\'[data-record-nav="previous"]\').disabled'))->toBeTrue();
    // The positive control on the same render: the other side is live.
    expect($firstPage->script('document.querySelector(\'[data-record-nav="next"]\').tagName'))->toBe('A');

    $lastPage = visit("/oriel-projects/{$last}/edit?".navActiveSetQuery())->inLightMode();

    $lastPage->assertSee('3 of 3');
    expect($lastPage->script('document.querySelector(\'[data-record-nav="next"]\').disabled'))->toBeTrue();
    expect($lastPage->script('document.querySelector(\'[data-record-nav="previous"]\').tagName'))->toBe('A');
});

it('re-derives the neighbour after an INSERT rather than repeating the current record', function () {
    seedInterleavedProjects();

    $charlie = navProjectId('Charlie rollout');

    visit("/oriel-projects/{$charlie}/edit?".navActiveSetQuery())
        ->inLightMode()
        ->assertSee('2 of 3');

    // A record inserted BEFORE Charlie in the filtered order. A stored offset
    // would now point one place short and hand the reader Alpha again.
    Project::factory()->create(['name' => 'Bravo rewrite', 'status' => 'active', 'due_date' => '2026-09-15', 'tags' => ['nav']]);

    visit("/oriel-projects/{$charlie}/edit?".navActiveSetQuery())
        ->inLightMode()
        ->assertSee('3 of 4')
        ->click('[data-record-nav="previous"]')
        // The record actually beside it now, which is the inserted one.
        ->assertPathIs('/oriel-projects/'.navProjectId('Bravo rewrite').'/edit')
        ->assertValue('[placeholder="Project name"]', 'Bravo rewrite');
});

it('re-derives the neighbour after a DELETE rather than skipping one', function () {
    seedInterleavedProjects();

    $echo = navProjectId('Echo rewrite');
    $charlie = navProjectId('Charlie rollout');

    visit("/oriel-projects/{$echo}/edit?".navActiveSetQuery())
        ->inLightMode()
        ->assertSee('3 of 3');

    // Charlie sits immediately before Echo in the filtered order. Removing it
    // shifts Echo down; a stored offset would then skip Alpha.
    Project::whereKey($charlie)->delete();

    visit("/oriel-projects/{$echo}/edit?".navActiveSetQuery())
        ->inLightMode()
        ->assertSee('2 of 2')
        ->click('[data-record-nav="previous"]')
        ->assertPathIs('/oriel-projects/'.navProjectId('Alpha survey').'/edit');
});

it('re-derives the neighbours in the new order after a RE-SORT', function () {
    seedInterleavedProjects();

    $charlie = navProjectId('Charlie rollout');

    // Ascending: Alpha, Charlie, Echo. Descending: Echo, Charlie, Alpha. The
    // same record, the same set, both neighbours swapped — which is what a
    // stored offset could not express at all.
    visit("/oriel-projects/{$charlie}/edit?".navActiveSetQuery())
        ->inLightMode()
        ->click('[data-record-nav="previous"]')
        ->assertPathIs('/oriel-projects/'.navProjectId('Alpha survey').'/edit');

    visit("/oriel-projects/{$charlie}/edit?sort=-name&filter[status][value]=active")
        ->inLightMode()
        ->click('[data-record-nav="previous"]')
        ->assertPathIs('/oriel-projects/'.navProjectId('Echo rewrite').'/edit');
});

it('says so, and offers no neighbour, when the record has left the set', function () {
    seedInterleavedProjects();

    $bravo = navProjectId('Bravo audit');

    // Bravo is `planned`, so under the active filter it is not in the set at
    // all. A key anchor can see that; a stored offset could not.
    $page = visit("/oriel-projects/{$bravo}/edit?".navActiveSetQuery())->inLightMode();

    $page->assertSee('no longer in the list you came from')
        ->assertDontSee('Previous record')
        ->assertDontSee('Next record');

    // The positive control: the same record, no filter, has both neighbours and
    // no notice. So the suppression above is the state and not a broken render.
    visit("/oriel-projects/{$bravo}/edit?sort=name")
        ->inLightMode()
        ->assertSee('Previous record')
        ->assertSee('Next record')
        ->assertSee('2 of 5')
        ->assertDontSee('no longer in the list you came from');
});

// The nav-by-saved-view interplay is pinned SERVER side instead, in
// ../oriel/tests/RecordNavigationTest.php, and that is the more precise place
// for it: `?view=` expands inside tableState() (ADR-0069 D1), which is upstream
// of everything this file can observe, and the projects table declares no views
// (they live on the users resource, which is index-only and has no record page).
// Pinning it here would have needed a seeded view whose only purpose was the
// test.

it('is axe-clean in both modes, at both an edge and in the middle of the set', function () {
    seedInterleavedProjects();

    $alpha = navProjectId('Alpha survey');
    $charlie = navProjectId('Charlie rollout');

    // The edge state has a disabled control in it, which is its own axe target:
    // a default-only scan would never see one.
    withoutMotion(visit("/oriel-projects/{$alpha}/edit?".navActiveSetQuery())->inLightMode())
        ->assertNoAccessibilityIssues();

    withoutMotion(visit("/oriel-projects/{$alpha}/edit?".navActiveSetQuery())->inDarkMode())
        ->assertNoAccessibilityIssues();

    withoutMotion(visit("/oriel-projects/{$charlie}/edit?".navActiveSetQuery())->inLightMode())
        ->assertNoAccessibilityIssues();

    withoutMotion(visit("/oriel-projects/{$charlie}/edit?".navActiveSetQuery())->inDarkMode())
        ->assertNoAccessibilityIssues();
});

it('gives both controls a target no smaller than the accessibility minimum', function () {
    seedInterleavedProjects();

    $charlie = navProjectId('Charlie rollout');

    // WCAG 2.5.8 asks for 24x24 CSS px. Measured rather than asserted from the
    // class, because a class can be present on a box that collapsed.
    $sizes = visit("/oriel-projects/{$charlie}/edit?".navActiveSetQuery())
        ->inLightMode()
        ->script('JSON.stringify(["previous","next"].map(s => { const r = document.querySelector(`[data-record-nav="${s}"]`).getBoundingClientRect(); return [r.width, r.height]; }))');

    foreach (json_decode((string) $sizes, true, flags: JSON_THROW_ON_ERROR) as $box) {
        expect($box[0])->toBeGreaterThanOrEqual(24)
            ->and($box[1])->toBeGreaterThanOrEqual(24);
    }
});
