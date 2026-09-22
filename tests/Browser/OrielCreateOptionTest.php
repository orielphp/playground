<?php

declare(strict_types=1);

use App\Models\Team;
use App\Models\User;

/**
 * ADR-0046 at the browser layer. The flagship is modal-in-modal: the user edit
 * modal holds a Team select whose create form opens a SECOND dialog over it, and
 * a success has to pop exactly one level, leave the parent open and dirty, and
 * show the new team selected by name.
 *
 * The selectors: the edit modal is the first dialog, the create modal the
 * second, so `[data-slot="dialog-content"] >> nth=1` is the create dialog while
 * both are open, and its disappearance beside the survival of nth=0 is the
 * one-level pop.
 */
const EDIT_DIALOG = '[data-slot="dialog-content"] >> nth=0';
const CREATE_DIALOG = '[data-slot="dialog-content"] >> nth=1';
const TEAM_SELECT = '[data-oriel-select="team_id"]';

/**
 * Records the body of every POST the client makes, so the correlation token is
 * asserted on the REQUEST rather than inferred from the result (rule 9): a
 * server that routed the pair by field name would paint an identical DOM.
 *
 * Idempotent per the ADR-0039 precedent: re-wrapping an already-wrapped send
 * captures the wrapper as the original and recurses until the stack gives out.
 */
const RECORD_BODIES_JS = <<<'JS'
    window.__orielBodies = [];

    if (!window.__orielSendProbe) {
        window.__orielSendProbe = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.send = function (body) {
            if (typeof body === 'string') {
                window.__orielBodies.push(body);
            } else if (body instanceof FormData) {
                window.__orielBodies.push(Array.from(body.keys()).join(',') + '|' + Array.from(body.values()).join(','));
            }
            return window.__orielSendProbe.call(this, body);
        };
    }

    if (!window.__orielFetchProbe) {
        window.__orielFetchProbe = window.fetch;
        window.fetch = function (input, init) {
            var body = init && init.body;
            if (typeof body === 'string') {
                window.__orielBodies.push(body);
            } else if (body instanceof FormData) {
                window.__orielBodies.push(Array.from(body.keys()).join(',') + '|' + Array.from(body.values()).join(','));
            }
            return window.__orielFetchProbe.call(window, input, init);
        };
    }
JS;

function seedCarolWithTeams(): void
{
    Team::create(['name' => 'Platform']);
    User::factory()->create(['name' => 'Carol Clark', 'email' => 'carol@example.com', 'role' => 'member']);
}

it('carries the correlation token in the create POST, not just in the resulting DOM', function () {
    seedCarolWithTeams();

    $page = withoutMotion(visit('/oriel-users'));
    $page->script(RECORD_BODIES_JS);

    $page->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->click('Edit')
        ->assertVisible(EDIT_DIALOG)
        ->click('[data-oriel-select-create-for="team_id"]')
        ->assertVisible(CREATE_DIALOG)
        ->fill(CREATE_DIALOG.' >> input >> nth=0', 'Reliability')
        ->click(CREATE_DIALOG.' >> button[type="submit"]')
        ->assertMissing(CREATE_DIALOG)
        // The token is a plumbing field on the body, so the POST carries it
        // beside the author's own field.
        ->assertScript(
            "window.__orielBodies.some(function (b) { return b.indexOf('_oriel_option_token') !== -1 && b.indexOf('Reliability') !== -1; })",
            true,
        )
        ->assertNoJavaScriptErrors();
});

it('pops exactly one level: the create modal closes and the edit modal survives', function () {
    seedCarolWithTeams();

    withoutMotion(visit('/oriel-users'))
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->click('Edit')
        ->assertVisible(EDIT_DIALOG)
        ->click('[data-oriel-select-create-for="team_id"]')
        // Both are open: the stack is two deep.
        ->assertScript("document.querySelectorAll('[data-slot=\"dialog-content\"]').length", 2)
        ->fill(CREATE_DIALOG.' >> input >> nth=0', 'Reliability')
        ->click(CREATE_DIALOG.' >> button[type="submit"]')
        // ...and exactly one left.
        ->assertScript("document.querySelectorAll('[data-slot=\"dialog-content\"]').length", 1)
        ->assertVisible(EDIT_DIALOG)
        ->assertSee('Edit user')
        ->assertNoJavaScriptErrors();
});

it('keeps the create modal open with its errors when the create form is invalid', function () {
    seedCarolWithTeams();

    withoutMotion(visit('/oriel-users'))
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->click('Edit')
        ->click('[data-oriel-select-create-for="team_id"]')
        ->assertVisible(CREATE_DIALOG)
        ->fill(CREATE_DIALOG.' >> input >> nth=0', 'x')
        ->click(CREATE_DIALOG.' >> button[type="submit"]')
        // Both dialogs are still open, and the error is on the create one.
        ->assertScript("document.querySelectorAll('[data-slot=\"dialog-content\"]').length", 2)
        ->assertSee('The name field must be at least 2 characters.')
        ->assertNoJavaScriptErrors();

    expect(Team::query()->count())->toBe(1);
});

it('shows the NEW team selected in the parent, with the parent still dirty', function () {
    seedCarolWithTeams();

    withoutMotion(visit('/oriel-users'))
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->click('Edit')
        ->assertVisible(EDIT_DIALOG)
        // Dirty an UNRELATED field first: the whole point of the id-scoped close
        // is that the parent form is untouched by the nested create.
        ->fill(EDIT_DIALOG.' >> input >> nth=0', 'Carol Edited')
        ->click('[data-oriel-select-create-for="team_id"]')
        ->fill(CREATE_DIALOG.' >> input >> nth=0', 'Reliability')
        ->click(CREATE_DIALOG.' >> button[type="submit"]')
        ->assertVisible(EDIT_DIALOG)
        // Rule 11: the property the reader describes is the VISIBLE selected
        // label, so this asserts what the select displays, not its state.
        ->assertSeeIn(TEAM_SELECT, 'Reliability')
        // ...and the value typed before the nested create survived it.
        ->assertValue(EDIT_DIALOG.' >> input >> nth=0', 'Carol Edited')
        ->assertNoJavaScriptErrors();
});

it('saves the parent with the created team, closing the whole loop', function () {
    seedCarolWithTeams();

    withoutMotion(visit('/oriel-users'))
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->click('Edit')
        ->click('[data-oriel-select-create-for="team_id"]')
        ->fill(CREATE_DIALOG.' >> input >> nth=0', 'Reliability')
        ->click(CREATE_DIALOG.' >> button[type="submit"]')
        ->assertSeeIn(TEAM_SELECT, 'Reliability')
        ->click('Save changes')
        ->assertMissing('[data-slot="dialog-content"]')
        ->assertNoJavaScriptErrors();

    $team = Team::query()->where('name', 'Reliability')->sole();

    expect(User::query()->where('email', 'carol@example.com')->sole()->team_id)->toBe($team->getKey());
});

it('reaches the create affordance from the keyboard and returns focus to the field it serves', function () {
    seedCarolWithTeams();

    withoutMotion(visit('/oriel-users'))
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->click('Edit')
        ->assertVisible(EDIT_DIALOG)
        // The affordance is an ordinary button in the tab order with a real
        // accessible name, so focusing and activating it needs no pointer.
        ->assertScript("document.querySelector('[data-oriel-select-create-for=\"team_id\"]').getAttribute('aria-label')", 'Create')
        ->keys('[data-oriel-select-create-for="team_id"]', ['Enter'])
        ->assertVisible(CREATE_DIALOG)
        ->fill(CREATE_DIALOG.' >> input >> nth=0', 'Reliability')
        ->click(CREATE_DIALOG.' >> button[type="submit"]')
        ->assertMissing(CREATE_DIALOG)
        ->assertSeeIn(TEAM_SELECT, 'Reliability')
        ->assertNoJavaScriptErrors();
});

it('gates accessibility on the stacked modals, settled, in light mode', function () {
    seedCarolWithTeams();

    withoutMotion(visit('/oriel-users')->inLightMode())
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->click('Edit')
        ->click('[data-oriel-select-create-for="team_id"]')
        ->assertVisible(CREATE_DIALOG)
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('gates accessibility on the stacked modals, settled, in dark mode', function () {
    seedCarolWithTeams();

    withoutMotion(visit('/oriel-users')->inDarkMode())
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->click('Edit')
        ->click('[data-oriel-select-create-for="team_id"]')
        ->assertVisible(CREATE_DIALOG)
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('leaves the geometry of a select with no create form unchanged', function () {
    // Rule 3(c): the affordance ships inside a flex row that is present either
    // way, so the claim "the control's width is unchanged without a button" is
    // asserted as computed geometry rather than assumed. The Role select on the
    // same modal declares no create form and is the control case; the Team
    // select beside it is the positive control.
    seedCarolWithTeams();

    withoutMotion(visit('/oriel-users'))
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->click('Edit')
        ->assertVisible(EDIT_DIALOG)
        ->assertScript(<<<'JS'
            (function () {
                var role = document.querySelector('[data-oriel-select="role"]');
                var row = role.parentElement;

                return Math.abs(role.getBoundingClientRect().width - row.getBoundingClientRect().width) < 1;
            })()
        JS, true)
        ->assertScript(<<<'JS'
            (function () {
                var team = document.querySelector('[data-oriel-select="team_id"]');
                var row = team.parentElement;

                return team.getBoundingClientRect().width < row.getBoundingClientRect().width - 24;
            })()
        JS, true)
        ->assertNoJavaScriptErrors();
});

it('renders the stacked modals at a narrow viewport without overflowing the page', function () {
    seedCarolWithTeams();

    withoutMotion(visit('/oriel-users')->resize(390, 844))
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->click('Edit')
        ->click('[data-oriel-select-create-for="team_id"]')
        ->assertVisible(CREATE_DIALOG)
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true)
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('creates a person from the page-level project form and selects it there', function () {
    User::factory()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.com']);

    withoutMotion(visit('/oriel-projects/create'))
        ->assertSee('Owner')
        ->click('[data-oriel-select-create-for="owner_id"]')
        ->assertVisible('[data-slot="dialog-content"]')
        ->assertSee('New person')
        ->fill('[data-slot="dialog-content"] input >> nth=0', 'Amara Okafor')
        ->fill('[data-slot="dialog-content"] input >> nth=1', 'amara@example.com')
        ->click('[data-slot="dialog-content"] button[type="submit"]')
        ->assertMissing('[data-slot="dialog-content"]')
        // The async, searchable select shows the created label with no options
        // reload: the pair IS the display contract (ADR-0031 D5).
        ->assertValue('[data-oriel-select="owner_id"] input', 'Amara Okafor')
        ->assertNoJavaScriptErrors();

    expect(User::query()->where('email', 'amara@example.com')->exists())->toBeTrue();
});

// ADR-0061 V3. Rule 3(c): a declared width is GEOMETRY, so this measures the
// resolved box rather than asserting a class is present. The submit label is the
// reader-facing half and is read off the button's own text.
it('paints the option modal at the declared width and labels its submit button (ADR-0061 V3)', function () {
    User::factory()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.com']);

    $page = withoutMotion(visit('/oriel-projects/create')->inLightMode())
        ->click('[data-oriel-select-create-for="owner_id"]')
        ->assertVisible('[data-slot="dialog-content"]')
        // The declared submit label replaces the localized "Create" default.
        ->assertSeeIn('[data-slot="dialog-content"] button[type="submit"]', 'Add person');

    // 2xl resolves to a 42rem cap. Measured against the twin below rather than
    // against a literal, because the point is that the declaration MOVED it.
    $ownerWidth = (int) $page->script(<<<'JS'
    Math.round(document.querySelector('[data-slot="dialog-content"]').getBoundingClientRect().width)
    JS);

    $page->click('[data-slot="dialog-content"] [data-slot="dialog-close"], [data-slot="dialog-content"] button:has-text("Cancel")')
        ->assertMissing('[data-slot="dialog-content"]');

    // The reviewer select declares neither setter, so its modal keeps the
    // defaults: narrower, and labelled "Create". The positive control that makes
    // the measurement above a reading rather than a coincidence.
    $page->click('[data-oriel-select-create-for="reviewer_id"]')
        ->assertVisible('[data-slot="dialog-content"]')
        ->assertSeeIn('[data-slot="dialog-content"] button[type="submit"]', 'Create');

    $reviewerWidth = (int) $page->script(<<<'JS'
    Math.round(document.querySelector('[data-slot="dialog-content"]').getBoundingClientRect().width)
    JS);

    expect($ownerWidth)->toBeGreaterThan($reviewerWidth);

    $page->assertNoJavaScriptErrors();
});

it('creates a team from inside a wizard step and gates that step on it', function () {
    Team::create(['name' => 'Platform']);

    $page = withoutMotion(visit('/oriel-wizard'));
    $page->script(RECORD_BODIES_JS);

    $page->click('[data-oriel-select-create-for="team_id"]')
        ->assertVisible('[data-slot="dialog-content"]')
        ->fill('[data-slot="dialog-content"] input >> nth=0', 'Reliability')
        ->click('[data-slot="dialog-content"] button[type="submit"]')
        ->assertMissing('[data-slot="dialog-content"]')
        ->assertSeeIn(TEAM_SELECT, 'Reliability')
        // The step still gates through ONE scoped Precognition round trip, and
        // the created field is inside that scope rather than beside it (rule 9:
        // the scope is a property of the request the client builds).
        ->fill('[placeholder="Apollo"]', 'Apollo')
        ->fill('[placeholder="ada@example.com"]', 'ada@example.com')
        ->click('Continue')
        ->assertScript(
            "window.__orielBodies.some(function (b) { return b.indexOf('team_id') !== -1; })",
            true,
        )
        ->assertNoJavaScriptErrors();
});

// ---------------------------------------------------------------------------
// PART 0b, carried from the ADR-0046 session, which shipped the token routing
// with no browser-layer proof that the pair reaches the RIGHT select.
//
// The staging is the whole point, and it took two attempts to get right in the
// earlier session: a wrong-candidate mutation needs at least two candidates. So
// two create-option selects on one page BOTH hold outstanding tokens when the
// pair arrives. A token is minted per open and released only on the next open or
// on unmount, so dismissing the first modal without submitting LEAVES its token
// registered, which is exactly the state that makes "consume the first pending
// handler" indistinguishable from "consume the token's handler" unless the pair
// is checked against the select that asked.
// ---------------------------------------------------------------------------

const OWNER_SELECT = '[data-oriel-select="owner_id"]';
const REVIEWER_SELECT = '[data-oriel-select="reviewer_id"]';

it('routes a created option to the select that asked, not to the one still waiting', function () {
    $page = withoutMotion(visit('/oriel-projects/create'));

    // Candidate one: open the OWNER select's create modal and dismiss it. Its
    // token stays registered, so it is a live candidate for any arrival.
    $page->click('[data-oriel-select-create-for="owner_id"]')
        ->assertVisible('[data-slot="dialog-content"]')
        // The create modal's only non-submit control is its close button, so the
        // dismissal goes through that rather than through a Cancel label.
        ->click('[data-slot="dialog-content"] button:not([type="submit"])')
        ->assertMissing('[data-slot="dialog-content"]');

    // Candidate two, and the one that actually asks.
    $page->click('[data-oriel-select-create-for="reviewer_id"]')
        ->assertVisible('[data-slot="dialog-content"]')
        // The create form's fields carry no placeholder, so they are reached by
        // position exactly as the modal-in-modal case above reaches them.
        ->fill('[data-slot="dialog-content"] >> input >> nth=0', 'Rhea Reviewer')
        ->fill('[data-slot="dialog-content"] >> input >> nth=1', 'rhea@example.com')
        ->click('[data-slot="dialog-content"] button[type="submit"]')
        ->assertMissing('[data-slot="dialog-content"]');

    // THE ASSERTION. The pair lands on the reviewer, and the owner select, which
    // is still holding an older token, is untouched. Both halves are needed: the
    // first alone passes on a broken router that happens to pick correctly, and
    // the second alone passes on a router that delivers nowhere at all.
    // A searchable select displays through its INPUT's value, not its text, which
    // is the same handle the single-select case above asserts on.
    $page->assertValue(REVIEWER_SELECT.' input', 'Rhea Reviewer')
        ->assertValue(OWNER_SELECT.' input', '')
        ->assertNoJavaScriptErrors();

    expect(User::where('email', 'rhea@example.com')->exists())->toBeTrue();
});

// ---------------------------------------------------------------------------
// ADR-0053 D2: the EDIT path at the browser layer.
//
// The staging is the two-select page the create routing pin already uses, rather
// than a new degenerate one: both selects hold outstanding tokens when the pair
// arrives, so "consume the token's handler" and "consume the first pending
// handler" are distinguishable. The mutation check named for this session lands
// here.
// ---------------------------------------------------------------------------

it('opens the edit modal FILLED, from a GET the client makes on open', function () {
    // Rule 9: the fill is a request, so the request is what proves the mechanism.
    // The filled input proves the response was applied; the recorded URL proves it
    // was read fresh from the option's own route rather than replayed from state.
    $team = Team::create(['name' => 'Platform']);
    User::factory()->create(['name' => 'Carol Clark', 'email' => 'carol@example.com', 'role' => 'member', 'team_id' => $team->getKey()]);

    $page = withoutMotion(visit('/oriel-users'));
    // Records every request URL on BOTH transports, because the prefill rides
    // Inertia's own XMLHttpRequest-based client rather than fetch: a fetch-only
    // probe sees the create POST and misses this one entirely.
    $page->script(<<<'JS'
        window.__orielRequests = [];
        if (!window.__orielXhrProbe) {
            window.__orielXhrProbe = XMLHttpRequest.prototype.open;
            XMLHttpRequest.prototype.open = function (method, url) {
                window.__orielRequests.push(String(method).toUpperCase() + ' ' + String(url));
                return window.__orielXhrProbe.apply(this, arguments);
            };
        }
    JS);

    $page->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->click('Edit')
        ->assertVisible(EDIT_DIALOG)
        // The team select starts with Platform selected, so the edit affordance is
        // present: v5's own visible(fn () => filled($state)).
        ->assertVisible('[data-oriel-select-edit-for="team_id"]')
        ->click('[data-oriel-select-edit-for="team_id"]')
        ->assertVisible(CREATE_DIALOG)
        ->assertSee('Rename team')
        ->assertValue(CREATE_DIALOG.' >> input >> nth=0', 'Platform')
        // Rule 9: the fill is a REQUEST, and this is the request. The url carries
        // the selected value substituted into {key}, so the values are read fresh
        // from the option's own route rather than replayed out of client state.
        ->assertScript(
            'window.__orielRequests.some(function (r) { return /^GET \\/oriel-teams\\/\\d+$/.test(r); })',
            true,
        )
        ->assertNoJavaScriptErrors();
});

it('replaces the label in place and keeps the selection, then saves the same team', function () {
    $team = Team::create(['name' => 'Platform']);
    User::factory()->create(['name' => 'Carol Clark', 'email' => 'carol@example.com', 'role' => 'member', 'team_id' => $team->getKey()]);

    withoutMotion(visit('/oriel-users'))
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->click('Edit')
        ->assertSeeIn(TEAM_SELECT, 'Platform')
        ->click('[data-oriel-select-edit-for="team_id"]')
        ->assertVisible(CREATE_DIALOG)
        ->fill(CREATE_DIALOG.' >> input >> nth=0', 'Reliability engineering')
        ->click(CREATE_DIALOG.' >> button[type="submit"]')
        ->assertMissing(CREATE_DIALOG)
        // Rule 11: the property the reader describes is the VISIBLE label of the
        // selection, and it is a REPLACEMENT rather than an addition, so the old
        // label is gone rather than sitting beside the new one.
        ->assertSeeIn(TEAM_SELECT, 'Reliability engineering')
        ->assertDontSeeIn(TEAM_SELECT, 'Platform')
        ->click('Save changes')
        ->assertMissing('[data-slot="dialog-content"]')
        ->assertNoJavaScriptErrors();

    // The key never changed, so the parent form still posts the same team, and no
    // second team was created.
    expect(Team::query()->count())->toBe(1)
        ->and($team->refresh()->name)->toBe('Reliability engineering')
        ->and(User::query()->where('email', 'carol@example.com')->sole()->team_id)->toBe($team->getKey());
});

it('keeps the edit modal open with its errors when the edit form is invalid', function () {
    $team = Team::create(['name' => 'Platform']);
    User::factory()->create(['name' => 'Carol Clark', 'email' => 'carol@example.com', 'role' => 'member', 'team_id' => $team->getKey()]);

    withoutMotion(visit('/oriel-users'))
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->click('Edit')
        ->click('[data-oriel-select-edit-for="team_id"]')
        ->assertVisible(CREATE_DIALOG)
        ->fill(CREATE_DIALOG.' >> input >> nth=0', 'x')
        ->click(CREATE_DIALOG.' >> button[type="submit"]')
        ->assertScript("document.querySelectorAll('[data-slot=\"dialog-content\"]').length", 2)
        ->assertSee('The name field must be at least 2 characters.')
        ->assertNoJavaScriptErrors();

    expect($team->refresh()->name)->toBe('Platform');
});

it('renders no edit affordance while nothing is selected, and one once something is', function () {
    // The positive control for the suppression, on one page: the Role select is
    // always filled and declares no edit form, and the Team select declares one and
    // starts empty for a user with no team.
    Team::create(['name' => 'Platform']);
    User::factory()->create(['name' => 'Carol Clark', 'email' => 'carol@example.com', 'role' => 'member', 'team_id' => null]);

    withoutMotion(visit('/oriel-users'))
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->click('Edit')
        ->assertVisible(EDIT_DIALOG)
        ->assertMissing('[data-oriel-select-edit-for="team_id"]')
        // ...and it appears as soon as a team is picked, which is the same
        // affordance rather than a different one.
        ->click(TEAM_SELECT)
        ->click('[role="option"] >> nth=0')
        ->assertVisible('[data-oriel-select-edit-for="team_id"]')
        ->assertNoJavaScriptErrors();
});

it('routes an EDITED option to the select that asked, not to the one still waiting', function () {
    // THE ROUTING PIN for the edit path, and the mutation target named in advance.
    // Two selects over the same relation, both holding outstanding tokens, and the
    // two people share a label prefix so a router matching by label rather than by
    // value+token lands somewhere visible.
    User::factory()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.com']);
    User::factory()->create(['name' => 'Ada Byron', 'email' => 'byron@example.com']);

    $page = withoutMotion(visit('/oriel-projects/create'));

    // Select a person in each, so both carry an edit affordance.
    $page->click(OWNER_SELECT.' input')
        ->click('[role="option"]:has-text("Ada Lovelace") >> nth=0')
        ->assertValue(OWNER_SELECT.' input', 'Ada Lovelace')
        ->click(REVIEWER_SELECT.' input')
        ->click('[role="option"]:has-text("Ada Byron") >> nth=0')
        ->assertValue(REVIEWER_SELECT.' input', 'Ada Byron');

    // Candidate one: open the OWNER select's edit modal and dismiss it. Its token
    // stays registered, so it is a live candidate for any arrival.
    $page->click('[data-oriel-select-edit-for="owner_id"]')
        ->assertVisible('[data-slot="dialog-content"]')
        // Dismissed with Escape rather than by clicking "the first non-submit
        // button": a prefilled dialog carries its own chrome while the GET is in
        // flight, so that selector is no longer unambiguous.
        ->keys('[data-slot="dialog-content"]', ['Escape'])
        ->assertMissing('[data-slot="dialog-content"]');

    // Candidate two, and the one that actually asks.
    $page->click('[data-oriel-select-edit-for="reviewer_id"]')
        ->assertVisible('[data-slot="dialog-content"]')
        // The modal came up filled from its own GET, which is what lets the case
        // change ONE field and submit the rest as they were.
        ->assertValue('[data-slot="dialog-content"] >> input >> nth=0', 'Ada Byron')
        ->assertValue('[data-slot="dialog-content"] >> input >> nth=1', 'byron@example.com')
        ->fill('[data-slot="dialog-content"] >> input >> nth=0', 'Ada Byron King')
        ->click('[data-slot="dialog-content"] button[type="submit"]')
        ->assertMissing('[data-slot="dialog-content"]');

    // Both halves: the pair lands on the reviewer, and the owner, still holding an
    // older token, keeps the label it had.
    $page->assertValue(REVIEWER_SELECT.' input', 'Ada Byron King')
        ->assertValue(OWNER_SELECT.' input', 'Ada Lovelace')
        ->assertNoJavaScriptErrors();

    expect(User::where('email', 'byron@example.com')->sole()->name)->toBe('Ada Byron King')
        ->and(User::where('email', 'ada@example.com')->sole()->name)->toBe('Ada Lovelace');
});

it('gates accessibility on the edit modal, settled, in both modes', function () {
    $team = Team::create(['name' => 'Platform']);
    User::factory()->create(['name' => 'Carol Clark', 'email' => 'carol@example.com', 'role' => 'member', 'team_id' => $team->getKey()]);

    foreach ([fn ($page) => $page->inLightMode(), fn ($page) => $page->inDarkMode()] as $mode) {
        withoutMotion($mode(visit('/oriel-users')))
            ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
            ->click('Edit')
            ->click('[data-oriel-select-edit-for="team_id"]')
            ->assertVisible(CREATE_DIALOG)
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
});

it('leaves the control room for two affordances without overflowing at 390', function () {
    // Rule 3(c): the row now holds up to TWO buttons beside the control, so the
    // claim that a narrow viewport still fits is computed geometry rather than an
    // assumption, and the control keeps a usable width rather than collapsing.
    $team = Team::create(['name' => 'Platform']);
    User::factory()->create(['name' => 'Carol Clark', 'email' => 'carol@example.com', 'role' => 'member', 'team_id' => $team->getKey()]);

    withoutMotion(visit('/oriel-users')->resize(390, 844))
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->click('Edit')
        ->assertVisible(EDIT_DIALOG)
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true)
        ->assertScript(<<<'JS'
            (function () {
                var team = document.querySelector('[data-oriel-select="team_id"]');
                var row = team.parentElement;
                var buttons = row.querySelectorAll('button[data-oriel-select-create], button[data-oriel-select-edit]');

                return buttons.length === 2 && team.getBoundingClientRect().width > row.getBoundingClientRect().width * 0.5;
            })()
        JS, true)
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

// ---- ADR-0093: "Create & create another" ----

const LABEL_SELECT = '[data-oriel-select="label_ids"]';
const LABEL_DIALOG = '[data-slot="dialog-content"]';

it('creates twice inside one modal, with a DIFFERENT token on each POST', function () {
    // The assertion that carries this member, and the only one a green DOM
    // cannot fake. A token is consumed on arrival, so before ADR-0093 the second
    // create re-sent the first token, was short-circuited before even the dev
    // warning about an unclaimed one, and was dropped in silence — the first
    // create painted identically either way.
    // The contact form, whose own submit persists nothing: the create-option
    // POST is the only write on the page, which is what this member is about.
    $page = withoutMotion(visit('/oriel-form'));
    $page->script(RECORD_BODIES_JS);

    $page->click('[data-oriel-select-create-for="label_ids"]')
        ->assertVisible(LABEL_DIALOG)
        ->fill(LABEL_DIALOG.' >> input >> nth=0', 'Urgent')
        ->click('[data-slot="create-another"]')
        // The modal is STILL OPEN and the boxes are empty, which is the whole
        // difference between this button and the ordinary submit beside it.
        ->assertVisible(LABEL_DIALOG)
        ->assertValue(LABEL_DIALOG.' >> input >> nth=0', '')
        ->fill(LABEL_DIALOG.' >> input >> nth=0', 'Blocked')
        ->click(LABEL_DIALOG.' >> button[type="submit"] >> nth=0')
        ->assertMissing(LABEL_DIALOG)
        // TWO posts, carrying TWO DIFFERENT tokens. Same token twice is exactly
        // what the shipped defect looked like.
        ->assertScript(
            '(function () { var t = window.__orielBodies.map(function (b) { var m = /_oriel_option_token[=:\\"]+([A-Za-z0-9_-]+)/.exec(decodeURIComponent(b)); return m && m[1]; }).filter(Boolean); return t.length >= 2 && t[0] !== t[1]; })()',
            true,
        )
        // And BOTH created labels are selected, which is what one arriving and
        // one being dropped would look like exactly half of.
        ->assertSee('Urgent')
        ->assertSee('Blocked')
        ->assertNoJavaScriptErrors();
});

it('draws no second submit on a single-value select, which is v5s own gate', function () {
    // The positive control for the gate: the same page's Team select replaces
    // rather than appends, so a second create there would discard the first.
    seedCarolWithTeams();

    withoutMotion(visit('/oriel-users'))
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->click('Edit')
        ->click('[data-oriel-select-create-for="team_id"]')
        ->assertVisible(CREATE_DIALOG)
        ->assertScript("!!document.querySelector('[data-slot=create-another]')", false)
        ->assertNoJavaScriptErrors();
});
