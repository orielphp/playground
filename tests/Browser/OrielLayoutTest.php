<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;

// ADR-0009 layer 4 for the ADR-0028 layout wave. Covers the profile grid's
// computed column count at a desktop and a narrow viewport (the elected L6
// verification approach: the browser layer asserts real resolved tracks, so a
// class-table typo or a Tailwind generation break reds here), the full-width
// fieldset span, and the users page's collapsible section: toggle, aria, the
// client-only state surviving a table sort's partial reload, and axe over the
// collapsed AND expanded settled states in both color modes.

uses(RefreshDatabase::class);

const SECTION_TRIGGER = '[data-slot="card-title"] h2 button';

it('renders the profile grid two columns wide at desktop width', function () {
    $page = visit('/oriel-profile')->resize(1280, 900);

    $tracks = $page->script(
        "getComputedStyle(document.querySelector('form .grid')).gridTemplateColumns.split(' ').length"
    );

    expect($tracks)->toBe(2);
});

it('stacks the profile grid at a narrow width', function () {
    $page = visit('/oriel-profile')->resize(390, 844);

    $tracks = $page->script(
        "getComputedStyle(document.querySelector('form .grid')).gridTemplateColumns.split(' ').length"
    );

    expect($tracks)->toBe(1);
});

it('spans the fieldset across the full grid width', function () {
    $page = visit('/oriel-profile')->resize(1280, 900);

    $gridColumn = $page->script(
        "getComputedStyle(document.querySelector('form .grid fieldset').parentElement).gridColumn"
    );

    expect($gridColumn)->toContain('1 / -1');
});

it('toggles the users about-section and keeps its state across a table sort', function () {
    seedThreeUsers();

    $page = withoutMotion(visit('/oriel-users')->inLightMode());

    // Collapsed from the wire flag: trigger present, content hidden.
    $page->assertAttribute(SECTION_TRIGGER, 'aria-expanded', 'false')
        ->assertDontSee('all driven by the wire envelope')
        ->click(SECTION_TRIGGER)
        ->assertAttribute(SECTION_TRIGGER, 'aria-expanded', 'true')
        ->assertSee('all driven by the wire envelope')
        // A sort is an Inertia partial reload on this same page (no visit);
        // the client-only open state must survive the envelope swap.
        ->click('Name')
        ->assertQueryStringHas('sort', 'name')
        ->assertAttribute(SECTION_TRIGGER, 'aria-expanded', 'true')
        ->assertSee('all driven by the wire envelope')
        // And it closes again.
        ->click(SECTION_TRIGGER)
        ->assertAttribute(SECTION_TRIGGER, 'aria-expanded', 'false')
        ->assertDontSee('all driven by the wire envelope')
        ->assertNoJavaScriptErrors();
});

it('passes accessibility with the section collapsed and expanded in light mode', function () {
    seedThreeUsers();

    withoutMotion(visit('/oriel-users')->inLightMode())
        ->assertNoAccessibilityIssues() // collapsed settled state
        ->click(SECTION_TRIGGER)
        ->assertSee('all driven by the wire envelope')
        ->assertNoAccessibilityIssues() // expanded settled state
        ->assertNoJavaScriptErrors();
});

it('passes accessibility with the section collapsed and expanded in dark mode', function () {
    seedThreeUsers();

    withoutMotion(visit('/oriel-users')->inDarkMode())
        ->assertNoAccessibilityIssues()
        ->click(SECTION_TRIGGER)
        ->assertSee('all driven by the wire envelope')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('renders the profile layout dark without regressions', function () {
    withoutMotion(visit('/oriel-profile')->inDarkMode())
        ->assertSee('Your profile')
        ->assertSee('Dates')
        ->assertSee('Preferences')
        ->assertSee('Expertise')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});
