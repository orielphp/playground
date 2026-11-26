<?php

// The shell's sidebar navigation, fed by the navigation statics on the pages and resources. The
// items are pinned in Feature/DemoNavItemsTest, the current-page mark in the renderer's shell
// test, and the visit, theme toggle and geometry in OrielShellTest.

it('passes accessibility with the nav present in light mode', function () {
    withoutMotion(visit('/oriel-check')->inLightMode())
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('passes accessibility with the nav present in dark mode', function () {
    withoutMotion(visit('/oriel-check')->inDarkMode())
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});
