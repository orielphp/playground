<?php

declare(strict_types=1);

// The form field wave. Covers the profile form's render, the native date picker, the tags
// add/remove keyboard model, the key-value add/remove rows, radio selection, server-side date
// bounds, the aggregated child-key error under a compound field, a live compound field, and axe in
// both modes.
//
// The form is grouped under Tabs, so a field sits in a panel that is rendered but hidden until its
// tab is active (unmountOnHide is off). Tests that drive a field outside the default Dates tab
// open its panel through the ?tab= parameter persistTabInQueryString() provides, which keeps the
// interaction on a visible control and exercises the restore path for free.

it('renders all five new fields and the submit button', function () {
    $page = withoutMotion(visit('/oriel-profile'));

    // Each field is behind its own tab, so the smoke test walks the three panels rather than
    // expecting everything visible at once.
    $page->assertSee('Your profile')
        ->assertVisible('input[type="date"]')
        ->assertSee('Save profile')
        ->assertNoAccessibilityIssues()
        ->click('[data-oriel-tab-trigger="preferences"]')
        ->assertVisible('[data-slot="radio-group"]')
        ->assertVisible('[aria-label="Product news"]')
        ->click('[data-oriel-tab-trigger="expertise"]')
        ->assertVisible('[placeholder="Add a skill and press Enter"]')
        ->assertSee('Add row')
        ->assertNoJavaScriptErrors();
});

it('submits the profile happily and shows the success toast', function () {
    $page = visit('/oriel-profile');

    // contact_preference defaults to email (a valid choice), so a valid submit
    // needs only the required birthday within the date bounds.
    $page->fill('input[type="date"]', '1990-05-01')
        ->submit()
        ->assertVisible('[data-sonner-toast][data-type="success"]')
        ->assertSee('Profile saved')
        ->assertNoJavaScriptErrors();
});

it('adds a tag with Enter and removes it with its delete button', function () {
    $page = visit('/oriel-profile?tab=expertise');

    $page->fill('[placeholder="Add a skill and press Enter"]', 'PHP')
        ->keys('[placeholder="Add a skill and press Enter"]', ['Enter'])
        ->assertSee('PHP')
        ->assertVisible('[aria-label="Remove PHP"]')
        ->click('[aria-label="Remove PHP"]')
        ->assertNotPresent('[aria-label="Remove PHP"]')
        ->assertNoJavaScriptErrors();
});

it('commits a mouse-clicked suggestion as a tag, clearing the input and keeping focus (ADR-0027 D7)', function () {
    $page = visit('/oriel-profile?tab=expertise');

    $skills = '[placeholder="Add a skill and press Enter"]';

    // Focus the input so the suggestion list appears, then click a suggestion.
    $page->click($skills)
        ->assertVisible('[data-oriel-tag-suggestion="PHP"]')
        ->click('[data-oriel-tag-suggestion="PHP"]')
        // A removable pill exists immediately, added verbatim with no separator.
        ->assertVisible('[aria-label="Remove PHP"]')
        // Focus stays in the input and the input is clear (no comma was typed).
        ->assertScript("document.activeElement === document.querySelector('{$skills}')", true)
        ->assertScript("document.querySelector('{$skills}').value", '')
        ->assertNoJavaScriptErrors();
});

it('commits an arbitrary typed skill that is not among the suggestions (free text preserved)', function () {
    $skills = '[placeholder="Add a skill and press Enter"]';

    // A plain Enter commits the literal typed text, even though the list is open, so a value
    // outside the suggestion set is never lost.
    visit('/oriel-profile?tab=expertise')
        ->fill($skills, 'Elixir')
        ->keys($skills, ['Enter'])
        ->assertVisible('[aria-label="Remove Elixir"]')
        ->assertNoJavaScriptErrors();
});

it('commits the highlighted suggestion when Enter follows arrow-key roving', function () {
    $skills = '[placeholder="Add a skill and press Enter"]';

    // Roving into the list with ArrowDown then pressing Enter takes the highlighted suggestion
    // rather than free text (the other half of the conditional Enter).
    withoutMotion(visit('/oriel-profile?tab=expertise'))
        ->click($skills)
        ->assertVisible('[data-oriel-tag-suggestion="PHP"]')
        ->keys($skills, ['ArrowDown'])
        ->keys($skills, ['Enter'])
        ->assertVisible('[aria-label="Remove Vue"]')
        ->assertNoJavaScriptErrors();
});

it('scrolls the suggestions listbox past its height cap rather than growing the form', function () {
    $skills = '[placeholder="Add a skill and press Enter"]';

    // Fourteen suggestions overflow the height-capped listbox, so its scrollable
    // viewport content is taller than its visible box instead of stretching the page.
    withoutMotion(visit('/oriel-profile?tab=expertise'))
        ->click($skills)
        ->assertVisible('[data-oriel-tag-listbox]')
        ->assertScript(<<<'JS'
            (function () {
                var box = document.querySelector('[data-oriel-tag-listbox]');
                if (!box) return 'no-listbox';
                var viewport = box.querySelector('[data-reka-combobox-viewport]') || box;
                return viewport.scrollHeight > viewport.clientHeight + 1;
            })()
        JS, true)
        ->assertNoJavaScriptErrors();
});

it('passes axe with the suggestions listbox open and settled, in light and dark', function () {
    $skills = '[placeholder="Add a skill and press Enter"]';

    // withoutMotion so the listbox opens instantly at full opacity: axe scans the settled, open
    // listbox, not the fade-in transient.
    withoutMotion(visit('/oriel-profile?tab=expertise')->inLightMode())
        ->click($skills)
        ->assertVisible('[data-oriel-tag-listbox]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();

    withoutMotion(visit('/oriel-profile?tab=expertise')->inDarkMode())
        ->click($skills)
        ->assertVisible('[data-oriel-tag-listbox]')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('adds and removes a key-value row', function () {
    $page = visit('/oriel-profile?tab=expertise');

    $page->assertNotPresent('[aria-label="Property"]')
        ->click('Add row')
        ->assertVisible('[aria-label="Property"]')
        ->fill('[aria-label="Property"]', 'role')
        ->fill('[aria-label="Detail"]', 'admin')
        ->click('[aria-label="Remove row"]')
        ->assertNotPresent('[aria-label="Property"]')
        ->assertNoJavaScriptErrors();
});

it('scopes a duplicate key to the offending row and leaves the field otherwise normal (ADR-0027 D8)', function () {
    $page = visit('/oriel-profile?tab=expertise');

    // Two metadata rows; the second repeats the first key, so it is the duplicate.
    $page->click('Add row')->click('Add row');

    // Both key inputs share the aria-label, so fill through native input events
    // (a direct fill would trip Playwright strict mode on the duplicate match).
    $page->script(<<<'JS'
        (function () {
            document.querySelectorAll('[aria-label="Property"]').forEach(function (input) {
                input.value = 'role';
                input.dispatchEvent(new Event('input', { bubbles: true }));
            });
        })()
    JS);

    // Exactly one key input, the offending second row, carries the invalid
    // treatment; the first row's key input stays normal.
    $page->assertScript("document.querySelectorAll('[aria-label=\"Property\"][aria-invalid=\"true\"]').length", 1)
        // The duplicate message is inline on the offending row: the invalid key
        // input is described by an element carrying the duplicate text.
        ->assertScript(<<<'JS'
            (function () {
                var input = document.querySelector('[aria-label="Property"][aria-invalid="true"]');
                if (!input) return 'no-invalid-input';
                var describedby = input.getAttribute('aria-describedby');
                var message = describedby && document.getElementById(describedby.trim().split(/\s+/).pop());
                return message ? message.textContent.trim() : 'none';
            })()
        JS, 'Keys must be unique.')
        // The field group as a whole stays normal: a client-known duplicate is a
        // per-row condition, not a whole-field invalid state.
        ->assertScript("document.querySelector('[aria-label=\"Property\"]').closest('[role=\"group\"]').hasAttribute('aria-invalid')", false)
        ->assertNoJavaScriptErrors();
});

it('selects a contact preference by clicking its option', function () {
    $page = visit('/oriel-profile?tab=preferences');

    // The default (email) starts checked; clicking another option moves it.
    $page->assertPresent('[data-slot="radio-group-item"][data-state="checked"]')
        ->click('Phone')
        ->assertPresent('[data-slot="radio-group-item"][data-state="checked"]')
        ->assertNoJavaScriptErrors();
});

it('enforces the date bounds on the server', function () {
    $page = visit('/oriel-profile');

    // The form is novalidate, so a below-min date reaches the server, which
    // rejects it and flips the field to aria-invalid.
    $page->fill('input[type="date"]', '1899-01-01')
        ->submit()
        ->assertAttribute('input[type="date"]', 'aria-invalid', 'true')
        ->assertDontSee('Profile saved')
        ->assertNoJavaScriptErrors();
});

it('aggregates a child-key error under the skills field (ADR-0027 D2)', function () {
    $page = withoutMotion(visit('/oriel-profile?tab=expertise'));

    // A tag over the 30-character limit fails skills.* max, keyed skills.0, and
    // the renderer aggregates that dotted child error under the one skills field.
    $page->fill('[placeholder="Add a skill and press Enter"]', str_repeat('a', 40))
        ->keys('[placeholder="Add a skill and press Enter"]', ['Enter'])
        ->keys('[placeholder="Add a skill and press Enter"]', ['Escape'])
        // The date input is in the Dates panel, present but hidden from here.
        ->click('[data-oriel-tab-trigger="dates"]')
        ->fill('input[type="date"]', '1990-05-01')
        ->submit()
        ->assertSee('30 characters')
        ->assertNoJavaScriptErrors();
});

it('aggregates a child-key error under the interests checkbox list (ADR-0027 D2)', function () {
    $page = withoutMotion(visit('/oriel-profile?tab=preferences'));

    // A dotted `interests.1` error must reach the checkbox list, as it does its sibling compound
    // fields. The reader path is the cross-field beta rule (asking never to be contacted and then
    // joining an invite-only programme), because every value a checkbox list can send is one of
    // its own options, so nothing else the reader does can fail a wildcard rule.
    $page->click('label:has-text("Do not contact")')
        ->click('label:has-text("Beta programme")')
        // birthday is required and lives in the Dates panel.
        ->click('[data-oriel-tab-trigger="dates"]')
        ->fill('input[type="date"]', '1990-05-01')
        ->submit()
        ->click('[data-oriel-tab-trigger="preferences"]')
        ->assertSee('contact preference we can reach you on');

    // The painted property, not the presence of a class. The vendored Field puts
    // `data-[invalid=true]:text-destructive` on the container, which is right for a field whose
    // content is one control and wrong for a list of five: one failing option would paint every
    // option label and both bulk buttons red, so the field would claim everything in it had
    // failed. The `text-foreground` reset is the remedy, and only a resolved colour can tell
    // whether it is still there.
    $painted = $page->script(<<<'JS'
        (function () {
            var group = document.querySelector('[role="group"][aria-invalid="true"]');
            var field = group.closest('[data-slot="field"]');

            return {
                ownLabel: getComputedStyle(document.getElementById(group.getAttribute('aria-labelledby'))).color,
                message: getComputedStyle(field.querySelector('[data-slot="field-error"]')).color,
                optionLabel: getComputedStyle(group.querySelector('[data-slot="field-label"]')).color,
                selectAll: getComputedStyle(field.querySelector('[data-slot="checkbox-list-select-all"]')).color,
            };
        })()
    JS);

    // The field's own label and the message carry the colour; the options and the
    // bulk buttons do not. Asserted as a relation rather than against a literal so
    // a theme retune cannot make this test lie.
    expect($painted['message'])->toBe($painted['ownLabel'])
        ->and($painted['optionLabel'])->not->toBe($painted['message'])
        ->and($painted['selectAll'])->toBe($painted['optionLabel']);

    $page->assertNoJavaScriptErrors();
});

it('leaves the interests list unmarked when the same options pass', function () {
    $page = withoutMotion(visit('/oriel-profile?tab=preferences'));

    // The positive control the assertion above needs: the SAME two clicks with a
    // reachable contact preference submit cleanly, so the message is a reaction
    // to the rule rather than to the checkbox list being selected at all.
    $page->click('label:has-text("Beta programme")')
        ->click('[data-oriel-tab-trigger="dates"]')
        ->fill('input[type="date"]', '1990-05-01')
        ->submit()
        ->assertSee('Profile saved')
        ->assertDontSee('contact preference we can reach you on')
        ->assertNoJavaScriptErrors();
});

it('validates the live skills field without a full submit', function () {
    $page = visit('/oriel-profile?tab=expertise');

    // skills is live(): adding tags triggers a precognitive validate of the field. Precognition
    // scopes validate-only to the named key, so the parent rule (max:5 items) is what live
    // validation catches; adding a sixth tag surfaces that error before any submit.
    $selector = '[placeholder="Add a skill and press Enter"]';

    foreach (['a', 'b', 'c', 'd', 'e', 'f'] as $tag) {
        $page->fill($selector, $tag)->keys($selector, ['Enter']);
    }

    $page->assertSee('5 items')
        ->assertDontSee('Profile saved')
        ->assertNoJavaScriptErrors();
});

it('navigates the radio group with the arrow keys', function () {
    $page = withoutMotion(visit('/oriel-profile?tab=preferences'));

    // The skip's stated cause holds: with an explicit click to put focus inside the group first,
    // the selection does not move, so it is not a focus-entry problem. The body names one radio (a
    // selector matching all three is refused by Playwright's strict mode before any key is
    // pressed) and asserts the roving result, because assertNoJavaScriptErrors() alone passes on a
    // key press that never lands.
    $page->click('[aria-label="Email"]')
        ->keys('[aria-label="Email"]', ['ArrowDown'])
        ->assertAttribute('[aria-label="Phone"]', 'aria-checked', 'true')
        ->assertAttribute('[aria-label="Email"]', 'aria-checked', 'false')
        ->assertNoJavaScriptErrors();
})->skip('reka-ui radio group: arrow-key roving does not move the selection through the Pest browser plugin\'s key presses. RE-VERIFIED 2026-08-17 at pest-plugin-browser 4.3.1 / playwright 1.61.1 / reka-ui 2.10.1, with withoutMotion AND an explicit focusing click, so it is neither the transition race that turned out to explain the portalled-menu skip nor a focus-entry problem. Unlike that one, the page-level withKeyDown() primitive is not an obvious remedy here, since the press does reach an element. Click selection is covered above; keyboard nav is verified in the agent-browser visual review.');

it('renders the profile form in dark mode', function () {
    $page = visit('/oriel-profile')->inDarkMode();

    $page->assertSee('Your profile')
        ->assertAttribute('[data-sonner-toaster]', 'data-theme', 'dark')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

// DatePicker: native() polarity and the dark calendar.

it('renders the native input by default and the vendored calendar for native(false) (ADR-0027 D4 polarity)', function () {
    $page = visit('/oriel-profile');

    // birthday declares no native flag, so it renders the browser's native date
    // input (the default). reminder is native(false), so it renders the calendar
    // popover trigger, not a native date input: the two modes are distinct.
    $page->assertVisible('input[type="date"]')
        ->assertVisible('[aria-label="Reminder date"]')
        // Exactly one native date input on the page (birthday); neither calendar field carries a
        // native date input of its own. Two native(false) fields (reminder and deadline) draw
        // calendar triggers; the polarity this test exists for is the one native input against
        // those triggers.
        ->assertScript("document.querySelectorAll('input[type=\"date\"]').length", 1)
        ->assertScript("document.querySelectorAll('[data-slot=\"popover-trigger\"]').length", 2)
        // The trigger's accessible name is the FIELD LABEL even though this
        // field declares no placeholder (the empty trigger otherwise names
        // neither itself nor the calendar dialog, an axe serious failure).
        ->assertScript("document.querySelector('[aria-label=\"Reminder date\"]').getAttribute('aria-label')", 'Reminder date')
        // The calendar-mode trigger always carries a decorative calendar icon, so this
        // placeholder-less empty trigger is never a blank outline button; the accessible name
        // stays the label.
        ->assertScript("document.querySelector('[aria-label=\"Reminder date\"] svg').getAttribute('aria-hidden')", 'true')
        // Opening the trigger reveals the vendored calendar, confirming native(false)
        // elected it rather than the input.
        ->click('[aria-label="Reminder date"]')
        ->assertVisible('[data-slot="calendar"]')
        ->assertNoJavaScriptErrors();
});

// The falsifier for the needs-review gate's `equalRatio` exception
// (Tests\Support\AxeIncompleteGate). axe measures the month and year selects at a
// 1:1 contrast ratio and it is RIGHT: the selects are `text-transparent` and a
// sibling paints the text for them, which is how a native select is styled
// consistently across platforms. The exception says so. It is only honest while
// the sibling actually paints, so that is asserted here rather than asserted
// about: if the overlay ever stops carrying the select's own text, the control
// is blank to a sighted reader and the 1:1 ratio is a real defect.
it('paints the calendar month and year in a sibling, which is what makes their 1:1 ratio honest', function () {
    $page = withoutMotion(visit('/oriel-profile'))
        ->click('[aria-label="Reminder date"]')
        ->assertVisible('[data-slot="calendar"]');

    $painted = $page->script(<<<'JS'
        Array.from(document.querySelectorAll('[data-slot="calendar"] select[data-slot="native-select"]')).map(function (select) {
            // Walk to whichever ancestor actually paints, rather than naming one:
            // both the NativeSelect wrapper and the caption cell carry `relative`,
            // so a fixed selector pins the wrong one and silently reads null.
            let scope = select.parentElement;

            while (scope && scope.querySelector(':scope > div.absolute') === null) {
                scope = scope.parentElement;
            }

            const overlay = scope === null ? null : scope.querySelector(':scope > div.absolute');

            return {
                label: select.getAttribute('aria-label'),
                transparent: getComputedStyle(select).color === 'rgba(0, 0, 0, 0)',
                shown: (select.options[select.selectedIndex] || {}).textContent?.trim() ?? null,
                overlay: overlay === null ? null : overlay.textContent.trim(),
            };
        })
    JS);

    expect($painted)->toHaveCount(2, 'Expected the month and the year select; the calendar layout changed.');

    foreach ($painted as $select) {
        expect($select['transparent'])->toBeTrue(
            "The {$select['label']} select is no longer text-transparent, so the equalRatio exception no longer describes it.",
        );
        // The overlay is not merely a duplicate of the select's own text, it is
        // the ONLY rendered value: the caption select carries no DOM selection
        // (selectedIndex is -1, so `shown` is null), which is why losing the
        // overlay would leave the control visually empty rather than merely
        // low-contrast, and why axe's 1:1 reading is honest rather than a defect.
        expect($select['shown'])->toBeNull();
        expect($select['overlay'])->not->toBeNull(
            "Nothing paints the {$select['label']} select's text, so a transparent select leaves it blank on screen.",
        )->and($select['overlay'])->not->toBe('');
    }
});

it('keeps the selected calendar day legible on hover and passes axe with the calendar open in dark mode (ADR-0027 stabilization)', function () {
    // Compares the selected day's computed background against a resolved var(--primary) probe,
    // robust to whatever colour space the token computes to. A dark hover must not fall to the
    // ghost accent fill (dark-on-dark under the dark primary-foreground text); the correct fill is
    // the light primary surface.
    $selectedDayFill = <<<'JS'
        (function () {
            var cell = document.querySelector('[data-slot="calendar-cell-trigger"][data-selected]');
            if (!cell) return 'no-selected-cell';
            var probe = document.createElement('div');
            probe.style.backgroundColor = 'var(--primary)';
            document.body.appendChild(probe);
            var primary = getComputedStyle(probe).backgroundColor;
            probe.remove();
            var bg = getComputedStyle(cell).backgroundColor;
            return bg === primary ? 'primary' : ('other:' + bg);
        })()
    JS;

    // withoutMotion so the popover opens instantly at full opacity: axe must scan the settled
    // calendar, not the fade-in transient, whose partial opacity blends the day text toward the
    // background and trips a false contrast failure.
    $page = withoutMotion(visit('/oriel-profile')->inDarkMode());

    $page->click('[aria-label="Reminder date"]')
        ->assertVisible('[data-slot="calendar"]')
        // Axe on the open, settled calendar in dark mode.
        ->assertNoAccessibilityIssues()
        // Select today, then hover the selected day: it must keep the light primary
        // surface under its dark text, not fall to the dark ghost-hover fill.
        ->click('[data-slot="calendar-cell-trigger"][data-today]')
        ->hover('[data-slot="calendar-cell-trigger"][data-selected]')
        ->assertScript($selectedDayFill, 'primary')
        ->assertNoJavaScriptErrors();
});

it('reaches a far-past date through the month and year dropdowns in three interactions (ADR-0027 date amendment)', function () {
    // The reminder field uses captionLayout('month-and-year'), so the caption
    // carries month and year <select> dropdowns. A 1990 date is three interactions
    // away: open the calendar, pick the year, pick a day, instead of hundreds of
    // prev-month presses. The year <select> is the one holding a 1990 option.
    withoutMotion(visit('/oriel-profile')->inLightMode())
        // 1: open the calendar.
        ->click('[aria-label="Reminder date"]')
        ->assertVisible('[data-slot="calendar"]')
        // 2: jump to 1990 through the year dropdown (the second caption select;
        // the month select is first).
        ->select('[data-slot="calendar"] [data-slot="native-select"] >> nth=1', '1990')
        // 3: pick a day (15 is always in-month, never an adjacent-month spill).
        ->click('[data-slot="calendar"] [data-slot="calendar-cell-trigger"]:text-is("15")')
        // the form received a 1990 Y-m-d, shown formatted on the trigger.
        ->assertScript("document.querySelector('[aria-label=\"Reminder date\"]').textContent.includes('1990')", true)
        ->assertNoJavaScriptErrors();
});

it('scopes color-scheme onto the native date input so its picker follows the theme (ADR-0027 date amendment)', function () {
    // The native birthday input carries scheme-light dark:scheme-dark, so the OS
    // date picker chrome renders dark in dark mode with zero host CSS. Reads the
    // computed color-scheme rather than the class, proving the utility resolved.
    $inputScheme = <<<'JS'
        (function () {
            var input = document.querySelector('input[type="date"]');
            return input ? getComputedStyle(input).colorScheme : 'no-input';
        })()
    JS;

    withoutMotion(visit('/oriel-profile')->inDarkMode())
        ->assertScript($inputScheme, 'dark')
        ->assertNoJavaScriptErrors();

    withoutMotion(visit('/oriel-profile')->inLightMode())
        ->assertScript($inputScheme, 'light')
        ->assertNoJavaScriptErrors();
});

// ---- The key-value drag binding ----

/**
 * Named for this file rather than shared with OrielRepeaterTest's sortableBoundTo(): Pest loads
 * every test file into one process, so a second top-level function of the same name is a fatal
 * redeclare, not an override.
 *
 * Addresses a key-value field by its accessible label rather than by a data attribute:
 * `[data-oriel-field="..."]` does not exist in the renderer at all, so such a selector reads as
 * though it scopes and matches nothing.
 */
function keyValueRowsSortableBoundTo(string $label, bool $rowsContainer = true): string
{
    $slot = $rowsContainer ? 'key-value-rows' : 'key-value';

    return <<<JS
        (function () {
            var groups = Array.from(document.querySelectorAll('[data-slot="key-value"]'));

            var group = groups.filter(function (candidate) {
                var labelled = document.getElementById(candidate.getAttribute('aria-labelledby'));

                return labelled !== null && labelled.textContent.trim() === '{$label}';
            })[0];

            if (group === undefined) {
                return 'no-field-labelled-{$label}';
            }

            var element = group.matches('[data-slot={$slot}]')
                ? group
                : group.querySelector('[data-slot={$slot}]');

            return element === null
                ? 'no-{$slot}'
                : Object.keys(element).some(function (key) { return key.indexOf('Sortable') === 0; });
        })()
    JS;
}

it('binds the key-value drag to the rows container, and to nothing else', function () {
    // OrielKeyValue binds Sortable through useSortable, as its three siblings do. A real pointer
    // drag cannot be driven from here (OrielRepeaterTest records why: SortableJS's non-fallback
    // path rides native HTML5 drag-and-drop, which only real input generates), so the
    // deterministic pin is that the binding exists on the right element. The keyboard reorder path
    // is covered in the renderer's own unit suite.
    $page = withoutMotion(visit('/oriel-profile?tab=expertise')->inLightMode());

    // Metadata is the reorderable() one, and it needs a row to drag.
    $page->assertVisible('[data-slot="key-value-add"]')
        ->click('Add row')
        ->assertScript(keyValueRowsSortableBoundTo('Metadata'), true);

    // The positive control the doctrine requires, twice over. The same probe
    // reads false on the group wrapper one level up, which never had a
    // Sortable, so the assertion above is not passing on a probe that answers
    // true to anything...
    $page->assertScript(keyValueRowsSortableBoundTo('Metadata', rowsContainer: false), false)
        // ...and false on Limits, the same component on the same tab rendered without
        // reorderable(), which is the discriminating case for the conditional element getter.
        ->assertScript(keyValueRowsSortableBoundTo('Limits'), false);

    $page->assertNoJavaScriptErrors();
});

// ---- the calendar tuners ----

// Scoped by the trigger's accessible name, which is how this file already
// identifies a picker (see the reminder assertion above). The calendar itself
// needs no scope: the popover teleports and only one is ever open.
it('opens on the focused month, in the field\'s locale, with the blocked days blocked', function () {
    // Four of the five tuners are readable in one open panel, which is why the
    // demo puts them all on one field. The month is the tell that matters most:
    // without defaultFocusedDate the calendar opens on today, so "März 2026"
    // proves the focus AND the locale in one string.
    withoutMotion(visit('/oriel-profile')->inLightMode())
        ->click('[aria-label="Deadline"]')
        ->assertVisible('[data-slot="calendar"]')
        ->assertSee('März')
        // weekStartsOnSunday(): the first weekday head is Sunday's, which in German is "S",
        // asserted as the whole row so a Monday-first calendar cannot pass on its trailing Sunday.
        ->assertScript(
            "[...document.querySelectorAll('[data-slot=\"calendar\"] th')].map(e => e.textContent.trim()).slice(0, 7).join('')",
            'SMDMDFS',
        )
        // disabledDates(): the two named days, and ONLY those two.
        ->assertScript(
            "[...new Set([...document.querySelectorAll('[data-slot=\"calendar\"] [data-disabled]')].map(e => e.textContent.trim()).filter(t => /^\\d+$/.test(t)))].sort().join(',')",
            '5,6',
        )
        ->assertNoJavaScriptErrors();
});

it('closes the panel on a day click, which is the one tuner a click is needed to see', function () {
    withoutMotion(visit('/oriel-profile')->inLightMode())
        ->click('[aria-label="Deadline"]')
        ->assertVisible('[data-slot="calendar"]')
        ->click('[data-slot="calendar"] [data-slot="calendar-cell-trigger"]:text-is("10")')
        ->assertMissing('[data-slot="calendar"]')
        // The value still wrote through: closing is all the flag decides.
        ->assertScript("document.querySelector('[aria-label=\"Deadline\"]').textContent.includes('10')", true)
        ->assertNoJavaScriptErrors();
});

it('scans the tuned calendar in both modes, because a disabled cell is new paint', function () {
    foreach (['light', 'dark'] as $mode) {
        $page = withoutMotion($mode === 'dark' ? visit('/oriel-profile')->inDarkMode() : visit('/oriel-profile')->inLightMode());

        $page->click('[aria-label="Deadline"]')
            ->assertVisible('[data-slot="calendar"]')
            ->assertPresent('[data-slot="calendar"] [data-disabled]')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
});

// ---- the TagsInput breadth ----

it('paints the tuned chips and leaves the untuned ones alone on the same page', function () {
    // `skills` above is a plain tags field and `labels` carries all five
    // members, so one page holds the contrast. A test that only looked at the
    // tuned field would pass on a renderer that painted every chip alike.
    withoutMotion(visit('/oriel-profile')->inLightMode())
        ->click('[data-oriel-tab-trigger="expertise"]')
        ->assertPresent('[data-oriel-tag]')
        ->assertScript(
            "[...document.querySelectorAll('[data-oriel-tag]')].map(e => e.textContent.trim()).join(',')",
            '#urgent,#backend',
        )
        // Every chip on the tuned field is success-coloured and grabbable, and
        // NO chip anywhere else is.
        ->assertScript(
            "[...document.querySelectorAll('[data-oriel-tag]')].every(e => e.className.includes('bg-success'))",
            true,
        )
        ->assertScript(
            "[...document.querySelectorAll('[data-oriel-tag]')].every(e => e.className.includes('cursor-grab'))",
            true,
        )
        ->assertNoJavaScriptErrors();
});

it('commits a tag on a declared split key, which is the member a keypress is needed to see', function () {
    withoutMotion(visit('/oriel-profile')->inLightMode())
        ->click('[data-oriel-tab-trigger="expertise"]')
        ->type('[placeholder="Add a label"]', 'shipping')
        ->keys('[placeholder="Add a label"]', ',')
        ->assertScript(
            "[...document.querySelectorAll('[data-oriel-tag]')].map(e => e.textContent.trim()).join(',')",
            '#urgent,#backend,#shipping',
        )
        ->assertNoJavaScriptErrors();
});

it('scans the tuned chips in both modes, because a success surface is new paint', function () {
    foreach (['light', 'dark'] as $mode) {
        $page = withoutMotion($mode === 'dark' ? visit('/oriel-profile')->inDarkMode() : visit('/oriel-profile')->inLightMode());

        $page->click('[data-oriel-tab-trigger="expertise"]')
            ->assertPresent('[data-oriel-tag]')
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
});

// ---- the segmented choice field ----

it('renders both toggle-button shapes with the semantics each one announces', function () {
    foreach (['light', 'dark'] as $mode) {
        $page = withoutMotion($mode === 'dark'
            ? visit('/oriel-profile?tab=preferences')->inDarkMode()
            : visit('/oriel-profile?tab=preferences')->inLightMode());

        // The whole reason this is not built on a toggle group: the single
        // control announces a mutually exclusive choice and the multiple one
        // announces independent ones, and the difference lives in the role and
        // in the native input type rather than in anything drawn.
        $page->assertSee('Profile visibility')
            ->assertVisible('[data-oriel-toggle-button="team"]')
            ->assertAttribute('[data-oriel-toggle-button="team"]', 'data-state', 'on')
            ->assertAttribute('[data-oriel-toggle-button="public"]', 'data-state', 'off')
            ->assertScript("document.querySelector('[data-oriel-toggle-button=team]').closest('[data-slot=toggle-buttons]').getAttribute('role')", 'radiogroup')
            ->assertScript("document.querySelector('[data-oriel-toggle-button=mon]').closest('[data-slot=toggle-buttons]').getAttribute('role')", 'group')
            ->assertScript("document.querySelector('[data-oriel-toggle-button=team]').closest('[data-slot=toggle-buttons]').querySelectorAll('input[type=radio]').length", 3)
            ->assertScript("document.querySelector('[data-oriel-toggle-button=mon]').closest('[data-slot=toggle-buttons]').querySelectorAll('input[type=checkbox]').length", 3)
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    }
});

// grouped() is a layout flag, so the assertion is computed geometry rather than presence: a bar
// clipping every label it is wide enough to show ("Team only" painted as "Team on...") passes a
// presence check and a track count.
it('paints every label in the joined bar in full', function () {
    $page = withoutMotion(visit('/oriel-profile?tab=preferences'));

    // The span is measured, not the button, and with no tolerance: the button is not the element
    // that overflows, and a `+ 1` meant for sub-pixel noise would swallow a one-pixel overflow.
    $page->assertScript(
        "[...document.querySelector('[data-oriel-toggle-button=team]').closest('[data-slot=toggle-buttons]').querySelectorAll('[data-oriel-toggle-button] span')].filter(s => s.scrollWidth > s.clientWidth).length",
        0,
    )
        // The positive control: the widest word really is wider than the
        // narrowest, so the zero above is labels fitting rather than a bar that
        // drew nothing.
        ->assertScript(
            "document.querySelector('[data-oriel-toggle-button=team]').getBoundingClientRect().width > document.querySelector('[data-oriel-toggle-button=private]').getBoundingClientRect().width",
            true,
        )
        ->assertNoJavaScriptErrors();
});

it('submits the value the reader clicked, not the one that was drawn', function () {
    // The assertion is on what leaves the browser. A DOM-only check passes on a control that
    // paints a selection and posts the default.
    $page = withoutMotion(visit('/oriel-profile?tab=preferences'));

    $page->click('[data-oriel-toggle-button="public"]')
        ->assertAttribute('[data-oriel-toggle-button="public"]', 'data-state', 'on')
        ->assertAttribute('[data-oriel-toggle-button="team"]', 'data-state', 'off')
        // The single control REPLACES, so choosing one deselects the other.
        ->assertScript("document.querySelector('[data-oriel-toggle-button=team]').closest('[data-slot=toggle-buttons]').querySelectorAll('input[type=radio]:checked').length", 1)
        // The multiple control ADDS, so a third day joins the two defaults.
        ->click('[data-oriel-toggle-button="wed"]')
        ->assertScript("document.querySelector('[data-oriel-toggle-button=mon]').closest('[data-slot=toggle-buttons]').querySelectorAll('input[type=checkbox]:checked').length", 3)
        ->assertNoJavaScriptErrors();
});

// v5.9.0's layout members are layout claims, so each is a painted position or size, never a class.
const TOGGLE_GEOMETRY_JS = <<<'JS'
    (function () {
        function box(value) {
            return document.querySelector('[data-oriel-toggle-button="' + value + '"]').getBoundingClientRect();
        }

        function wrapper(value) {
            return document.querySelector('[data-oriel-toggle-button="' + value + '"]').parentElement.getBoundingClientRect();
        }

        function group(value) {
            return document.querySelector('[data-oriel-toggle-button="' + value + '"]').closest('[data-slot="toggle-buttons"]').getBoundingClientRect();
        }

        function field(value) {
            return document.querySelector('[data-oriel-toggle-button="' + value + '"]').closest('[data-slot="field"]').getBoundingClientRect();
        }

        var word = document.querySelector('[data-oriel-toggle-button="someday"] span');
        var round = function (n) { return Math.round(n * 10) / 10; };

        return {
            // Down each column: normal sits under low, and urgent starts the second column.
            downColumn: round(box('normal').left - box('low').left) === 0 && box('normal').top > box('low').top,
            nextColumn: box('urgent').left > box('low').right && round(box('urgent').top - box('low').top) === 0,
            // Across each row under gridDirection('row').
            acrossRow: round(box('cozy').top - box('compact').top) === 0 && box('cozy').left > box('compact').right,
            wrapsRow: box('comfortable').top > box('compact').bottom && round(box('comfortable').left - box('compact').left) === 0,
            // A grid button hugs its word; the long one is cut at its track instead of spilling.
            hugs: box('low').width < wrapper('low').width - 1,
            truncates: word.scrollWidth > word.clientWidth && box('someday').right <= wrapper('someday').right + 0.5,
            // fullWidth fills the track, the joined bar and the inline row.
            fillsTrack: round(box('compact').width - wrapper('compact').width) === 0,
            // The painted buttons, measured against the field: the bar's own box paints nothing.
            // The last button sits one pixel in, where the joined bar collapses its inner borders.
            fillsBar: round(box('saturday').left - field('saturday').left) === 0 && round(wrapper('monday').right - field('saturday').right) === 0 && round(field('saturday').right - box('monday').right) === 1,
            barControl: box('public').right < field('team').right - 1,
            fillsRow: round(box('weekly').right - group('weekly').right) === 0 && round(box('never').width - wrapper('never').width) === 0,
            rowControl: round(box('fri').right - group('fri').right) !== 0,
            heights: [box('saturday').height, box('low').height, box('compact').height, box('never').height].map(round),
        };
    })()
JS;

it('fills columns down by default and across under row, and buttons hug their word until fullWidth', function () {
    $page = resizeAndSettle(withoutMotion(visit('/oriel-profile?tab=preferences')->inLightMode()), 1280, 900);

    $geometry = $page->script(TOGGLE_GEOMETRY_JS);

    expect($geometry)->toMatchArray([
        'downColumn' => true,
        'nextColumn' => true,
        'acrossRow' => true,
        'wrapsRow' => true,
        'hugs' => true,
        'truncates' => true,
        'fillsTrack' => true,
        'fillsBar' => true,
        'barControl' => true,
        'fillsRow' => true,
        'rowControl' => true,
    ]);

    // xs, md, lg and xl: four sizes, four heights, in order.
    expect($geometry['heights'])->toEqual([24, 32, 36, 40]);

    $page->assertNoJavaScriptErrors();
});

it('keeps a disabled-with-tooltip option reachable, and scans the open tooltip', function () {
    // v5's own behaviour (ToggleButtons.php:118). The tooltip is a non-default state, so it is its
    // own axe target.
    $page = withoutMotion(visit('/oriel-profile?tab=preferences')->inDarkMode());

    $page->hover('[data-oriel-toggle-button="public"]')
        ->assertSee('A public profile is indexed by search engines.')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});
