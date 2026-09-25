<?php

declare(strict_types=1);

// ADR-0009 layer 4 for ADR-0105: v5's slider over a real noUiSlider in a real
// browser. What the reader sees is read off the resolved paint and the geometry
// (rule 3c: `vertical` and the pips change layout), what the client sends is read
// off the request (rule 9), and every name off the accessibility attributes.

const SLD_PROBE_JS = <<<'JS'
    window.__sld = [];
    if (!window.__sldProbe) {
        window.__sldProbe = true;
        const open = XMLHttpRequest.prototype.open;
        const send = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.open = function (method, url) {
            this.__sld = { method: String(method).toUpperCase(), url: String(url), body: null };
            return open.apply(this, arguments);
        };
        XMLHttpRequest.prototype.send = function (body) {
            if (this.__sld) {
                this.__sld.body = typeof body === 'string' ? body : null;
                window.__sld.push(this.__sld);
            }
            return send.call(this, body);
        };
    }
JS;

/** The handles, in document order: 0-1 budget, 2 rating, 3 distance, 4 temperature, 5 nights. */
function sldHandle(int $index): string
{
    return '.oriel-slider [role="slider"] >> nth='.$index;
}

function sldReady(mixed $page): mixed
{
    $page->script('new Promise((resolve) => { const tick = () => document.querySelectorAll(".oriel-slider [role=slider]").length === 6 ? resolve(true) : setTimeout(tick, 25); tick(); })');

    return $page;
}

/** @return array<string, mixed> */
function sldLastPost(mixed $page): array
{
    $posts = array_values(array_filter(
        array_map(static fn (mixed $entry): array => (array) $entry, (array) $page->script('window.__sld')),
        static fn (array $request): bool => $request['method'] === 'POST' && str_ends_with($request['url'], '/oriel-slider'),
    ));

    return (array) json_decode((string) end($posts)['body'], true);
}

/** @return list<array<string, mixed>> */
function sldHandles(mixed $page): array
{
    return json_decode((string) $page->script(<<<'JS'
        JSON.stringify([...document.querySelectorAll('.oriel-slider [role="slider"]')].map((handle) => ({
            name: (handle.getAttribute('aria-labelledby') || '').split(' ').map((id) => {
                const node = document.getElementById(id).cloneNode(true);
                node.querySelectorAll('[aria-hidden="true"]').forEach((hidden) => hidden.remove());
                return node.textContent.trim();
            }).join(' '),
            now: handle.getAttribute('aria-valuenow'),
            text: handle.getAttribute('aria-valuetext'),
            orientation: handle.getAttribute('aria-orientation'),
            tabindex: handle.getAttribute('tabindex'),
            disabled: handle.getAttribute('aria-disabled'),
            invalid: handle.getAttribute('aria-invalid'),
            described: (handle.getAttribute('aria-describedby') || '').split(' ').filter(Boolean).map((id) => document.getElementById(id)?.textContent.trim()),
        })))
    JS), true);
}

it('draws every slider with a name per handle, and passes axe', function (string $mode) {
    $page = sldReady(withoutMotion(visit('/oriel-slider')->{$mode}())->assertSee('Trip preferences'));

    $handles = sldHandles($page);

    // D3, past v5: a range's two handles are told apart by position, where v5
    // names both with the one label.
    expect(array_column($handles, 'name'))->toBe([
        'Nightly budget 1 of 2',
        'Nightly budget 2 of 2',
        'Minimum rating',
        'Distance from the centre',
        'Pool temperature',
        'Nights',
    ])
        ->and(array_column($handles, 'now'))->toBe(['200.0', '700.0', '0.0', '1.0', '26.0', '3.0'])
        ->and($handles[4]['orientation'])->toBe('vertical')
        ->and($handles[0]['described'])->toBe(['Drag either end, or the filled middle to move both.']);

    $page->assertNoAccessibilityIssues();
})->with(['inLightMode', 'inDarkMode']);

// v5's touch model is noUiSlider's stylesheet (`touch-action: none` on the
// target and all it holds), which Oriel restates rather than imports, so the
// property is asserted where a finger lands.
it('keeps a finger on the track from scrolling the page', function () {
    $page = sldReady(visit('/oriel-slider'));

    expect($page->script('[".noUi-target", ".noUi-handle", ".noUi-connect"].map((selector) => getComputedStyle(document.querySelector(".oriel-slider " + selector)).touchAction)'))
        ->toBe(['none', 'none', 'none']);
});

it('posts what the keyboard set, one number per handle (rule 9)', function () {
    $page = sldReady(withoutMotion(visit('/oriel-slider')->inLightMode()));
    $page->script(SLD_PROBE_JS);

    $page->keys(sldHandle(1), ['End'])
        ->keys(sldHandle(2), ['ArrowRight', 'ArrowRight', 'ArrowRight'])
        ->keys(sldHandle(3), ['ArrowRight'])
        ->keys(sldHandle(4), ['ArrowUp']);

    $page->click('button[type="submit"] >> text=Save preferences')->assertSee('Preferences saved');

    // The distance has no step, so a key moves it noUiSlider's default tenth of
    // the range, rounded by decimalPlaces(1).
    expect(sldLastPost($page))->toBe(['budget' => [200, 1000], 'rating' => 3, 'distance' => 3, 'temperature' => 27, 'nights' => 3])
        // Exact wording (Playwright's text match ignores case).
        ->and($page->script('[...document.querySelectorAll("[data-sonner-toast]")].map((toast) => toast.textContent).join(" ")'))
        ->toContain('Between 200 and 1000 a night, at least 3 stars, within 3 km.');
});

it('refuses an untouched rating under the slider, and marks the handle', function (string $mode) {
    $page = sldReady(withoutMotion(visit('/oriel-slider')->{$mode}()));

    $page->click('button[type="submit"] >> text=Save preferences');
    $page->script('new Promise((resolve) => { const tick = () => document.querySelector(".oriel-slider [aria-invalid=true]") ? resolve(true) : setTimeout(tick, 25); tick(); })');

    $rating = sldHandles($page)[2];

    expect($rating['invalid'])->toBe('true')
        ->and($rating['described'])->toBe(['Choose at least one star.'])
        ->and(array_filter(array_column(sldHandles($page), 'invalid')))->toHaveCount(1);

    $page->assertNoAccessibilityIssues();
})->with(['inLightMode', 'inDarkMode']);

it('moves a handle where the track is tapped, and where it is dragged', function () {
    $page = sldReady(withoutMotion(visit('/oriel-slider')->inLightMode()));

    // Drag: the rating handle, at 0, onto the "1" pip.
    $page->drag(sldHandle(2), '.oriel-slider >> nth=1 >> .noUi-value >> nth=1');

    expect(sldHandles($page)[2]['now'])->toBe('1.0');

    // Tap: Behavior::Tap is v5's default, so a press on the track lands the
    // handle there. 80% of a 0-5 track stepped by 1 is 4.
    $page->script(<<<'JS'
        (() => {
            const track = document.querySelectorAll('.oriel-slider .noUi-target')[1];
            const box = track.getBoundingClientRect();
            const at = { clientX: box.left + box.width * 0.8, clientY: box.top + box.height / 2, bubbles: true, buttons: 1, button: 0 };
            track.querySelector('.noUi-base').dispatchEvent(new MouseEvent('mousedown', at));
            document.dispatchEvent(new MouseEvent('mouseup', at));
        })()
    JS);

    expect(sldHandles($page)[2]['now'])->toBe('4.0');
});

it('holds a disabled slider out of the tab order and says so', function () {
    $page = sldReady(visit('/oriel-slider'));
    $nights = sldHandles($page)[5];

    expect($nights['disabled'])->toBe('true')
        ->and($nights['tabindex'])->toBeNull()
        // Positive control: an enabled neighbour is reachable and says nothing.
        ->and(sldHandles($page)[4]['tabindex'])->toBe('0')
        ->and(sldHandles($page)[4]['disabled'])->toBeNull();
});

// Rule 3(c): the track, the thumb, the tooltips and the pips are placed by
// transforms and absolute positions, which presence and axe pass whatever they
// paint, so each is measured.
it('lays the thumb on the track, the tooltip above it, the pips below, and the vertical track upright', function () {
    $page = sldReady(withoutMotion(visit('/oriel-slider')->inLightMode()));

    $geometry = json_decode((string) $page->script(<<<'JS'
        (() => {
            const box = (element) => { const r = element.getBoundingClientRect(); return { top: r.top, bottom: r.bottom, left: r.left, right: r.right, width: r.width, height: r.height, cx: r.left + r.width / 2, cy: r.top + r.height / 2 }; };
            const sliders = [...document.querySelectorAll('.oriel-slider')];
            const budget = sliders[0];
            const temperature = sliders[3];
            return JSON.stringify({
                track: box(budget.querySelector('.noUi-target')),
                handle: box(budget.querySelector('.noUi-handle')),
                tooltip: box(budget.querySelector('.noUi-tooltip')),
                pips: box(budget.querySelector('.noUi-pips')),
                firstValue: box(budget.querySelector('.noUi-value')),
                upright: box(temperature.querySelector('.noUi-target')),
                uprightHandle: box(temperature.querySelector('.noUi-handle')),
                uprightTooltip: box(temperature.querySelector('.noUi-tooltip')),
                uprightPips: box(temperature.querySelector('.noUi-pips')),
            });
        })()
    JS), true);

    expect($geometry['track']['height'])->toEqual(6)
        ->and($geometry['handle']['width'])->toEqual(16)
        ->and($geometry['handle']['height'])->toEqual(16)
        ->and(abs($geometry['handle']['cy'] - $geometry['track']['cy']))->toBeLessThanOrEqual(1.0)
        // 200 of 0-1000 is a fifth of the way along.
        ->and(abs($geometry['handle']['cx'] - ($geometry['track']['left'] + $geometry['track']['width'] * 0.2)))->toBeLessThanOrEqual(1.0)
        ->and($geometry['tooltip']['bottom'])->toBeLessThan($geometry['handle']['top'])
        ->and(abs($geometry['tooltip']['cx'] - $geometry['handle']['cx']))->toBeLessThanOrEqual(1.0)
        ->and($geometry['pips']['top'])->toBeGreaterThanOrEqual($geometry['track']['bottom'])
        ->and($geometry['firstValue']['top'])->toBeGreaterThan($geometry['track']['bottom'])
        // v5's 10rem vertical track, 0.375rem wide, its tooltip to the left and
        // its pips to the right.
        ->and($geometry['upright']['height'])->toEqual(160)
        ->and($geometry['upright']['width'])->toEqual(6)
        ->and(abs($geometry['uprightHandle']['cx'] - $geometry['upright']['cx']))->toBeLessThanOrEqual(1.0)
        ->and($geometry['uprightTooltip']['right'])->toBeLessThan($geometry['uprightHandle']['left'])
        ->and($geometry['uprightPips']['left'])->toBeGreaterThanOrEqual($geometry['upright']['right']);
});

// The contrast pairs axe cannot judge (a pseudo-less absolutely placed label, a
// UI boundary), resolved on a canvas from the painted colours, in both modes.
it('paints pip labels and tooltips readable and the thumb\'s edge visible, in both modes', function (string $mode) {
    $page = sldReady(withoutMotion(visit('/oriel-slider')->{$mode}()));

    $contrast = json_decode((string) $page->script(<<<'JS'
        (() => {
            const canvas = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
            const paint = (...layers) => {
                canvas.clearRect(0, 0, 1, 1);
                layers.forEach((layer) => { canvas.fillStyle = layer; canvas.fillRect(0, 0, 1, 1); });
                return [...canvas.getImageData(0, 0, 1, 1).data.slice(0, 3)];
            };
            const luminance = (rgb) => rgb.reduce((sum, channel, i) => {
                const c = channel / 255;
                return sum + [0.2126, 0.7152, 0.0722][i] * (c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4);
            }, 0);
            const ratio = (a, b) => { const x = luminance(a), y = luminance(b); return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05); };
            const surface = (element) => {
                for (let node = element; node; node = node.parentElement) {
                    const background = getComputedStyle(node).backgroundColor;
                    if (background !== 'rgba(0, 0, 0, 0)') return background;
                }
                return 'rgb(255, 255, 255)';
            };
            const slider = document.querySelector('.oriel-slider');
            const value = slider.querySelector('.noUi-value');
            const tooltip = slider.querySelector('.noUi-tooltip');
            const handle = slider.querySelector('.noUi-handle');
            const page = paint(surface(slider));
            return JSON.stringify({
                dark: document.documentElement.classList.contains('dark'),
                pip: ratio(paint(getComputedStyle(value).color), page),
                tooltip: ratio(paint(getComputedStyle(tooltip).color), paint(surface(tooltip))),
                thumbEdge: ratio(paint(getComputedStyle(handle).borderTopColor), page),
                fill: ratio(paint(getComputedStyle(slider.querySelector('.noUi-connect')).backgroundColor), page),
            });
        })()
    JS), true);

    expect($contrast['dark'])->toBe($mode === 'inDarkMode')
        ->and($contrast['pip'])->toBeGreaterThanOrEqual(4.5)
        ->and($contrast['tooltip'])->toBeGreaterThanOrEqual(4.5)
        ->and($contrast['thumbEdge'])->toBeGreaterThanOrEqual(3.0)
        ->and($contrast['fill'])->toBeGreaterThanOrEqual(3.0);
})->with(['inLightMode', 'inDarkMode']);
