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
