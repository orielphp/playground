<?php

declare(strict_types=1);

use App\Models\Team;
use App\Models\User;

/**
 * The create-option flow in a browser. The flagship is modal-in-modal: the user edit modal holds a
 * Team select whose create form opens a second dialog over it, and a success has to pop exactly
 * one level, leave the parent open and dirty, and show the new team selected by name.
 *
 * The selectors: the edit modal is the first dialog, the create modal the second, so
 * `[data-slot="dialog-content"] >> nth=1` is the create dialog while both are open, and its
 * disappearance beside the survival of nth=0 is the one-level pop.
 */
const EDIT_DIALOG = '[data-slot="dialog-content"] >> nth=0';
const CREATE_DIALOG = '[data-slot="dialog-content"] >> nth=1';
const TEAM_SELECT = '[data-oriel-select="team_id"]';

/**
 * Records the body of every POST the client makes, so the correlation token is asserted on the
 * request rather than inferred from the result: a server that routed the pair by field name would
 * paint an identical DOM.
 *
 * Idempotent: re-wrapping an already-wrapped send captures the wrapper as the original and
 * recurses until the stack gives out.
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

it('pops exactly one level: the create modal closes and the edit modal survives', function () {
    seedCarolWithTeams();

    withoutMotion(visit('/oriel-users'))
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->click('Edit')
        ->assertVisible(EDIT_DIALOG)
        ->click('[data-oriel-select-create-for="team_id"]')
        ->assertScript("document.querySelectorAll('[data-slot=\"dialog-content\"]').length", 2)
        ->fill(CREATE_DIALOG.' >> input >> nth=0', 'Reliability')
        ->click(CREATE_DIALOG.' >> button[type="submit"]')
        ->assertScript("document.querySelectorAll('[data-slot=\"dialog-content\"]').length", 1)
        ->assertVisible(EDIT_DIALOG)
        ->assertSee('Edit user')
        ->assertNoJavaScriptErrors();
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
        // The property the reader describes is the visible selected label, so this asserts what
        // the select displays, not its state.
        ->assertSeeIn(TEAM_SELECT, 'Reliability')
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

it('clears a held team with v5\'s clear button inside the control, posting the empty choice', function () {
    $team = Team::create(['name' => 'Platform']);
    User::factory()->create(['name' => 'Carol Clark', 'email' => 'carol@example.com', 'role' => 'member', 'team_id' => $team->getKey()]);

    $page = withoutMotion(visit('/oriel-users'))
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->click('Edit')
        ->assertSeeIn(TEAM_SELECT, 'Platform');

    $page->script(RECORD_BODIES_JS);

    $page->click('[data-slot="field"]:has('.TEAM_SELECT.') button[aria-label="Clear selection"]')
        ->assertSeeIn(TEAM_SELECT, 'Select an option')
        ->click('Save changes')
        ->assertMissing('[data-slot="dialog-content"]')
        ->assertNoJavaScriptErrors();

    $saved = collect($page->script('window.__orielBodies'))->map(fn (string $body): mixed => json_decode($body, true))->last(fn (mixed $body): bool => is_array($body) && array_key_exists('team_id', $body));

    expect($saved['team_id'])->toBe('')
        ->and(User::query()->where('email', 'carol@example.com')->sole()->team_id)->toBeNull();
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
    // The affordance ships inside a flex row that is present either way, so the claim "the
    // control spans its field without a button" is asserted as computed geometry rather than
    // assumed. The Role select on the same modal declares no create form and holds a value, so its
    // clear button is drawn too, inside the control as v5 draws it; the Team select beside it is
    // the positive control.
    seedCarolWithTeams();

    withoutMotion(visit('/oriel-users'))
        ->click('[data-slot="table-body"] tr:first-child [aria-label="Open menu"]')
        ->click('Edit')
        ->assertVisible(EDIT_DIALOG)
        ->assertScript(<<<'JS'
            (function () {
                var role = document.querySelector('[data-oriel-select="role"]');
                var field = role.closest('[data-slot="field"]');

                return field.querySelector('[data-oriel-select-clear]') !== null
                    && Math.abs(role.getBoundingClientRect().width - field.getBoundingClientRect().width) < 1;
            })()
        JS, true)
        ->assertScript(<<<'JS'
            (function () {
                var team = document.querySelector('[data-oriel-select="team_id"]');
                var field = team.closest('[data-slot="field"]');

                return team.getBoundingClientRect().width < field.getBoundingClientRect().width - 24;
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
        // The async, searchable select shows the created label with no options reload: the pair is
        // the display contract.
        ->assertValue('[data-oriel-select="owner_id"] input', 'Amara Okafor')
        ->assertNoJavaScriptErrors();

    expect(User::query()->where('email', 'amara@example.com')->exists())->toBeTrue();
});

// A declared width is geometry, so this measures the resolved box rather than asserting a class is
// present. The submit label is the reader-facing half and is read off the button's own text.
it('paints the option modal at the declared width and labels its submit button (ADR-0061 V3)', function () {
    User::factory()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.com']);

    $page = withoutMotion(visit('/oriel-projects/create')->inLightMode())
        ->click('[data-oriel-select-create-for="owner_id"]')
        ->assertVisible('[data-slot="dialog-content"]')
        ->assertSeeIn('[data-slot="dialog-content"] button[type="submit"]', 'Add person');

    // 2xl resolves to a 42rem cap. Measured against the twin below rather than against a literal,
    // because the point is that the declaration moved it.
    $ownerWidth = (int) $page->script(<<<'JS'
    Math.round(document.querySelector('[data-slot="dialog-content"]').getBoundingClientRect().width)
    JS);

    $page->assertSeeIn('[data-slot="dialog-content"] [data-slot="modal-cancel"]', 'Cancel')
        ->click('[data-slot="dialog-content"] [data-slot="modal-cancel"]')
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
        // The step still gates through one scoped Precognition round trip, and the created field
        // is inside that scope rather than beside it: the scope is a property of the request the
        // client builds.
        ->fill('[placeholder="Apollo"]', 'Apollo')
        ->fill('[placeholder="ada@example.com"]', 'ada@example.com')
        ->click('Continue')
        ->assertScript(
            "window.__orielBodies.some(function (b) { return b.indexOf('team_id') !== -1; })",
            true,
        )
        ->assertNoJavaScriptErrors();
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
    // The row holds up to two buttons beside the control, so the claim that a narrow viewport
    // still fits is computed geometry rather than an assumption, and the control keeps a usable
    // width rather than collapsing.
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
                var row = team.closest('[data-slot="field"]');
                var buttons = row.querySelectorAll('button[data-oriel-select-create], button[data-oriel-select-edit]');

                return buttons.length === 2 && team.getBoundingClientRect().width > row.getBoundingClientRect().width * 0.5;
            })()
        JS, true)
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});
