<?php

declare(strict_types=1);

/**
 * FusedGroup, drawn. A bordered control is not one that reads as a single box: presence and axe both
 * pass on three separate inputs under one label, so the geometry assertions measure the borders each
 * member really paints, where the members sit against one another and where the one error lands.
 */
const FG_GEOMETRY = <<<'JS'
    (function () {
        function box(el) {
            if (!el) { return null; }
            var r = el.getBoundingClientRect();
            return { left: r.left, right: r.right, top: r.top, bottom: r.bottom, width: r.width, height: r.height };
        }
        function group(id) {
            var wrapper = document.querySelector('[data-testid="' + id + '"]');
            var region = wrapper.querySelector('[data-slot=fused-group]');
            var controls = [].slice.call(region.querySelectorAll('input:not([type=hidden]), [data-slot=select-trigger], button[data-slot=button]'));
            var cells = [].slice.call(region.querySelector('[data-slot=fused-grid]').children);
            function w(el, side) { return parseFloat(getComputedStyle(el)['border' + side + 'Width']); }
            return {
                region: box(region),
                regionBorder: w(region, 'Top'),
                controls: controls.map(box),
                controlBorders: controls.map(function (c) { return w(c, 'Top') + w(c, 'Left') + w(c, 'Bottom') + w(c, 'Right'); }),
                controlShadows: controls.map(function (c) { return getComputedStyle(c).boxShadow; }),
                cells: cells.map(box),
                cellRules: cells.map(function (c) { return { s: w(c, 'Left'), t: w(c, 'Top') }; }),
                scrollWidth: document.documentElement.scrollWidth,
                clientWidth: document.documentElement.clientWidth,
            };
        }
        return { location: group('fg-location'), address: group('fg-address'), stay: group('fg-stay') };
    })()
JS;

const FG_NAMES = <<<'JS'
    (() => {
        window.axe.setup(document.documentElement);
        const name = (el) => window.axe.commons.text.accessibleTextVirtual(window.axe.utils.getNodeFromTree(el)).trim();
        try {
            const out = {};
            for (const id of ['fg-location', 'fg-address', 'fg-stay']) {
                const region = document.querySelector('[data-testid="' + id + '"] [data-slot=fused-group]');
                const label = document.getElementById(region.getAttribute('aria-labelledby'));
                out[id] = {
                    group: name(region),
                    labelText: label ? label.textContent.replace('*', '').trim() : null,
                    members: [].slice.call(region.querySelectorAll('input:not([type=hidden]), [data-slot=select-trigger], button[data-slot=button]')).map(function (c) {
                        var l = c.id ? document.querySelector('label[for="' + c.id + '"]') : null;
                        return { name: name(c), forResolves: !!l, labelText: l ? l.textContent.trim() : null, hiddenLabel: l ? getComputedStyle(l).position === 'absolute' : null };
                    }),
                };
            }
            return out;
        } finally { window.axe.teardown(); }
    })()
JS;

const FG_ERROR = <<<'JS'
    (function () {
        function box(el) { var r = el.getBoundingClientRect(); return { left: r.left, top: r.top, bottom: r.bottom, right: r.right }; }
        var wrapper = document.querySelector('[data-testid="fg-location"]');
        var region = wrapper.querySelector('[data-slot=fused-group]');
        var errors = wrapper.querySelectorAll('[data-slot=field-error]');
        var inputs = [].slice.call(region.querySelectorAll('input:not([type=hidden]), [data-slot=select-trigger]'));
        return {
            errorCount: errors.length,
            errorText: errors.length ? errors[0].textContent.trim() : null,
            errorId: errors.length ? errors[0].id : null,
            error: errors.length ? box(errors[0]) : null,
            region: box(region),
            regionInvalid: region.getAttribute('aria-invalid'),
            regionDescribedBy: region.getAttribute('aria-describedby'),
            memberInvalid: inputs.map(function (i) { return i.getAttribute('aria-invalid'); }),
            memberDescribedBy: inputs.map(function (i) { return i.getAttribute('aria-describedby'); }),
            memberErrors: region.querySelectorAll('[data-slot=field-error]').length,
            otherGroupErrors: document.querySelectorAll('[data-testid="fg-address"] [data-slot=field-error], [data-testid="fg-stay"] [data-slot=field-error]').length,
        };
    })()
JS;

const FG_CAPTURE = <<<'JS'
    (function () {
        window.__fgRequests = [];
        var open = XMLHttpRequest.prototype.open, setHeader = XMLHttpRequest.prototype.setRequestHeader, send = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.setRequestHeader = function (k, v) { (this.__h = this.__h || {})[k.toLowerCase()] = v; return setHeader.call(this, k, v); };
        XMLHttpRequest.prototype.send = function (body) { window.__fgRequests.push({ headers: this.__h || {}, body: typeof body === 'string' ? body : null }); return send.call(this, body); };
        var f = window.fetch;
        window.fetch = function (input, init) {
            var h = {};
            var src = (init && init.headers) || {};
            if (typeof src.forEach === 'function') { src.forEach(function (v, k) { h[String(k).toLowerCase()] = v; }); }
            else { Object.keys(src).forEach(function (k) { h[k.toLowerCase()] = src[k]; }); }
            window.__fgRequests.push({ headers: h, body: init && typeof init.body === 'string' ? init.body : null });
            return f.call(this, input, init);
        };
    })()
JS;

it('draws each group as one bordered box: the group owns the border and no member paints one', function () {
    $g = withoutMotion(visit('/oriel-fused-group')->inLightMode()->resize(1280, 900))->script(FG_GEOMETRY);

    foreach (['location', 'address', 'stay'] as $key) {
        expect($g[$key]['regionBorder'])->toEqual(1, $key);

        foreach ($g[$key]['controlBorders'] as $i => $width) {
            expect($width)->toEqual(0, "$key member $i paints its own border");
        }

        foreach ($g[$key]['controlShadows'] as $i => $shadow) {
            expect($shadow)->toBe('none', "$key member $i paints its own ring");
        }

        // Every control sits inside the one box.
        foreach ($g[$key]['controls'] as $i => $c) {
            expect($c['left'])->toBeGreaterThanOrEqual($g[$key]['region']['left'] - 0.5, "$key $i")
                ->and($c['right'])->toBeLessThanOrEqual($g[$key]['region']['right'] + 0.5, "$key $i")
                ->and($c['top'])->toBeGreaterThanOrEqual($g[$key]['region']['top'] - 0.5, "$key $i")
                ->and($c['bottom'])->toBeLessThanOrEqual($g[$key]['region']['bottom'] + 0.5, "$key $i");
        }
    }

    // Positive control: a field outside any group still paints its own border, so the zero above is
    // the group's rule at work and not a control that never had one.
    $outside = withoutMotion(visit('/oriel-inline-label')->inLightMode()->resize(1280, 900))
        ->script("parseFloat(getComputedStyle(document.querySelector('[data-testid=\"il-name\"] input')).borderTopWidth)");
    expect($outside)->toEqual(1);
});

it('stacks the members one above the other by default and separates them with one rule', function () {
    $g = withoutMotion(visit('/oriel-fused-group')->inLightMode()->resize(1280, 900))->script(FG_GEOMETRY)['location'];

    expect($g['controls'])->toHaveCount(2)
        ->and($g['controls'][1]['top'])->toBeGreaterThanOrEqual($g['controls'][0]['bottom'] - 1.5)
        ->and(abs($g['controls'][0]['left'] - $g['controls'][1]['left']))->toBeLessThan(1)
        // The second cell carries the rule above it; the first's is clipped under the group's border.
        ->and($g['cellRules'][1]['t'])->toEqual(1)
        ->and($g['cellRules'][1]['s'])->toEqual(1);
});

it('lays the members out on the grid from md, the span doubling the first and the last wrapping alone', function () {
    $g = withoutMotion(visit('/oriel-fused-group')->inLightMode()->resize(1280, 900))->script(FG_GEOMETRY)['address'];

    expect($g['controls'])->toHaveCount(3);

    [$area, $zip, $visit] = $g['controls'];

    // Three tracks: the area spans two and the zip fills the third, so the date wraps to a row of
    // its own under the area, one track wide.
    expect(abs($area['top'] - $zip['top']))->toBeLessThan(2)
        ->and($zip['left'])->toBeGreaterThanOrEqual($area['right'] - 1.5)
        ->and($area['width'] / $zip['width'])->toBeGreaterThan(1.6)->toBeLessThan(2.4)
        ->and($visit['top'])->toBeGreaterThanOrEqual($area['bottom'] - 1.5)
        ->and(abs($visit['left'] - $area['left']))->toBeLessThan(1)
        ->and(abs($visit['width'] - $zip['width']))->toBeLessThan(2);
});

it('stacks the same group on a phone, with nothing overflowing the page', function () {
    $g = withoutMotion(visit('/oriel-fused-group')->inLightMode()->resize(390, 844))->script(FG_GEOMETRY);

    [$area, $zip, $visit] = $g['address']['controls'];

    expect($zip['top'])->toBeGreaterThanOrEqual($area['bottom'] - 1.5)
        ->and($visit['top'])->toBeGreaterThanOrEqual($zip['bottom'] - 1.5)
        ->and($g['address']['scrollWidth'])->toBeLessThanOrEqual($g['address']['clientWidth']);

    foreach (['location', 'address', 'stay'] as $key) {
        expect($g[$key]['region']['right'])->toBeLessThanOrEqual($g[$key]['clientWidth'] + 0.5, $key);
    }
});

it('names the group by its label and each member by its own hidden one, in both layouts', function (string $width) {
    $names = withoutMotion(visit('/oriel-fused-group')->inLightMode()->resize((int) $width, 900))->script(FG_NAMES);

    expect($names['fg-location']['labelText'])->toBe('Location')
        ->and($names['fg-address']['labelText'])->toBe('Address')
        ->and($names['fg-stay']['labelText'])->toBe('Stay');

    foreach ($names as $id => $group) {
        expect($group['group'])->toContain($group['labelText']);

        foreach ($group['members'] as $member) {
            // The label is a real label, hidden, and `for` resolves to the control it names.
            expect($member['forResolves'])->toBeTrue($id)
                ->and($member['hiddenLabel'])->toBeTrue($id)
                ->and($member['labelText'])->not->toBe('');
        }
    }

    expect(array_column($names['fg-location']['members'], 'labelText'))->toBe(['City', 'Country'])
        ->and(array_column($names['fg-address']['members'], 'labelText'))->toBe(['Area', 'ZIP', 'Visit date']);
})->with(['desktop' => '1280', 'phone' => '390']);

it('shows one error under the group, on the failing member, and nowhere else', function () {
    $page = withoutMotion(visit('/oriel-fused-group')->inLightMode()->resize(1280, 900));

    // Positive control: before any submit nothing is invalid.
    $before = $page->script(FG_ERROR);
    expect($before['errorCount'])->toBe(0)->and($before['regionInvalid'])->toBeNull();

    $page->submit()->assertPresent('[data-testid="fg-location"] [data-slot="field-error"]');

    $e = $page->script(FG_ERROR);

    expect($e['errorCount'])->toBe(1)
        ->and($e['errorText'])->not->toBe('')
        ->and($e['error']['top'])->toBeGreaterThanOrEqual($e['region']['bottom'] - 0.5)
        ->and($e['memberErrors'])->toBe(0)
        ->and($e['regionInvalid'])->toBe('true')
        ->and($e['regionDescribedBy'])->toBe($e['errorId'])
        // The failing member is `city`, the first; the select that passed is not invalid.
        ->and($e['memberInvalid'])->toBe(['true', null])
        ->and($e['memberDescribedBy'][0])->toBe($e['errorId'])
        ->and($e['otherGroupErrors'])->toBe(0);
});

it('validates a member through Precognition on blur and puts its error under the group', function () {
    $page = withoutMotion(visit('/oriel-fused-group')->inLightMode()->resize(1280, 900));
    $page->script(FG_CAPTURE);

    $page->type('[data-testid="fg-address"] [data-slot="fused-grid"] > div:nth-child(2) input', '12');
    $page->script('document.activeElement.blur()');
    $page->assertScript("window.__fgRequests.some((r) => (r.headers['precognition-validate-only'] || '').includes('zip'))", true);

    $requests = $page->script('window.__fgRequests');
    $validated = array_values(array_filter((array) $requests, fn ($r) => str_contains((string) ($r['headers']['precognition-validate-only'] ?? ''), 'zip')));

    // The client asked for exactly this member, and sent the value it holds.
    expect($validated)->not->toBeEmpty()
        ->and($validated[0]['headers']['precognition'] ?? null)->toBe('true')
        ->and((string) $validated[0]['body'])->toContain('"zip":"12"');

    $page->assertPresent('[data-testid="fg-address"] [data-slot="field-error"]')
        ->assertSeeIn('[data-testid="fg-address"] [data-slot="field-error"]', 'ZIP');

    $zip = $page->script("document.querySelector('[data-testid=\"fg-address\"] [data-slot=fused-grid] > div:nth-child(2) input').getAttribute('aria-invalid')");
    expect($zip)->toBe('true');
});

it('passes axe in light mode at desktop and phone width', function (string $width) {
    $page = withoutMotion(visit('/oriel-fused-group')->inLightMode()->resize((int) $width, 900));

    $page->assertSee('Location')->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
})->with(['desktop' => '1280', 'phone' => '390']);

it('passes axe in dark mode at desktop and phone width', function (string $width) {
    $page = withoutMotion(visit('/oriel-fused-group')->inDarkMode()->resize((int) $width, 900));

    $page->assertSee('Location')->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
})->with(['desktop' => '1280', 'phone' => '390']);

it('passes axe with the error showing, in both modes at both widths', function (string $mode, string $width) {
    $page = visit('/oriel-fused-group');
    $page = withoutMotion(($mode === 'dark' ? $page->inDarkMode() : $page->inLightMode())->resize((int) $width, 900));

    $page->submit()->assertPresent('[data-testid="fg-location"] [data-slot="field-error"]')->assertNoAccessibilityIssues();
})->with([
    'light desktop' => ['light', '1280'],
    'light phone' => ['light', '390'],
    'dark desktop' => ['dark', '1280'],
    'dark phone' => ['dark', '390'],
]);

it('shows which member has keyboard focus, since the group\'s ring alone does not', function () {
    $page = withoutMotion(visit('/oriel-fused-group')->inLightMode()->resize(1280, 900));

    $page->click('[data-testid="fg-location"] input')->keys('[data-testid="fg-location"] input', 'Tab');

    $focus = $page->script(<<<'JS'
        (function () {
            var el = document.activeElement;
            var s = getComputedStyle(el);
            return { slot: el.getAttribute('data-slot'), inGroup: !!el.closest('[data-testid="fg-location"]'),
                     outlineStyle: s.outlineStyle, outlineWidth: parseFloat(s.outlineWidth) };
        })()
    JS);

    // The select's trigger took focus and draws its own outline inside the group's box.
    expect($focus['slot'])->toBe('select-trigger')
        ->and($focus['inGroup'])->toBeTrue()
        ->and($focus['outlineStyle'])->toBe('solid')
        ->and($focus['outlineWidth'])->toBeGreaterThanOrEqual(2);
});

const FG_HELPER = <<<'JS'
    (function () {
        var wrapper = document.querySelector('[data-testid="fg-location"]');
        var region = wrapper.querySelector('[data-slot=fused-group]');
        var helper = [].slice.call(wrapper.querySelectorAll('*')).filter(function (el) {
            return el.children.length === 0 && el.textContent.trim() === 'Where the trip starts.';
        })[0];
        var error = wrapper.querySelector('[data-slot=field-error]');
        return {
            helperTop: helper ? helper.getBoundingClientRect().top : null,
            helperInsideRegion: helper ? region.contains(helper) : null,
            regionBottom: region.getBoundingClientRect().bottom,
            errorTop: error ? error.getBoundingClientRect().top : null,
            helperOutsideOthers: document.querySelectorAll('[data-testid="fg-address"], [data-testid="fg-stay"]')[0].textContent.indexOf('Where the trip starts.'),
        };
    })()
JS;

it('draws the helper text under the group box and above its error', function () {
    $page = withoutMotion(visit('/oriel-fused-group')->inLightMode()->resize(1280, 900));

    $h = $page->script(FG_HELPER);

    expect($h['helperTop'])->not->toBeNull()
        ->and($h['helperInsideRegion'])->toBeFalse()
        ->and($h['helperTop'])->toBeGreaterThanOrEqual($h['regionBottom'] - 0.5)
        ->and($h['errorTop'])->toBeNull()
        ->and($h['helperOutsideOthers'])->toBe(-1);

    $page->submit()->assertPresent('[data-testid="fg-location"] [data-slot="field-error"]');

    $after = $page->script(FG_HELPER);

    expect($after['errorTop'])->toBeGreaterThanOrEqual($after['helperTop']);
});
