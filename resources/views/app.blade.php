<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"  @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="description" content="Oriel playground: Laravel pages and resources built from PHP schemas and drawn by a Vue renderer.">

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script>
            (function() {
                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{-- The axe gate's page-side recorder. The Pest browser plugin loads axe-core into the page
             only when an assertion asks for it, and its assertion reads only `result.violations`,
             so needs-review findings never reach the suite. This wraps `window.axe.run`, whenever
             axe arrives, to post the whole result to the suite's collector, which applies the
             gate. Inert wherever no axe harness loads axe, and sent only where the suite runs. --}}
        @env(['local', 'testing'])
        @verbatim
        <script>
            (function () {

                // What a scan saw of the dialog lifecycle, shared with the tests that wait on it:
                // whether a dialog is in the DOM, and whether chrome outside every dialog is still
                // hidden from assistive tech (reka's hideOthers() writes aria-hidden) while holding
                // something focusable, which is what `aria-hidden-focus` inspects.
                window.__orielScanState = function () {
                    const dialogs = [...document.querySelectorAll('[role="dialog"], [role="alertdialog"], [aria-modal="true"], dialog[open]')];

                    return {
                        modalOpen: dialogs.length > 0,
                        chromeHidden: [...document.querySelectorAll('[aria-hidden="true"], [inert]')].some((element) =>
                            !dialogs.some((dialog) => dialog.contains(element) || element.contains(dialog))
                            && element.querySelector('a[href], button, input, select, textarea, [tabindex]') !== null),
                    };
                };

                // Where a node sat in the shell's sidebar when the scan ended. axe evaluates the
                // navigation scrolled out of the sidebar's scroll box and cannot resolve its
                // background there, and only these facts let an exception cover exactly that.
                const place = window.__orielAxePlace = (target) => {
                    let element = null;

                    try {
                        element = target.length === 1 ? document.querySelector(target[0]) : null;
                    } catch (error) {
                        // An unresolvable target stays unplaced, which no exception treats as known.
                    }

                    if (element === null) {
                        return null;
                    }

                    const box = element.closest('[data-sidebar="content"]');
                    const inner = element.getBoundingClientRect();
                    const outer = box && box.getBoundingClientRect();

                    return {
                        inSidebar: element.closest('[data-slot="sidebar"]') !== null,
                        inShellNavigation: element.closest('[data-slot="shell-navigation"]') !== null,
                        outsideSidebarScrollBox: outer !== null
                            && (inner.top < outer.top || inner.bottom > outer.bottom),
                    };
                };

                const wrap = (axe) => {
                    if (!axe || typeof axe.run !== 'function' || axe.__orielGateWrapped) {
                        return;
                    }

                    axe.__orielGateWrapped = true;

                    const run = axe.run.bind(axe);

                    axe.run = async function (...args) {
                        const startedWith = window.__orielScanState();
                        const result = await run(...args);

                        try {
                            await fetch('/__oriel-axe', {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json' },
                                keepalive: true,
                                body: JSON.stringify({
                                    url: location.pathname + location.search,
                                    theme: document.documentElement.classList.contains('dark') ? 'dark' : 'light',
                                    background: getComputedStyle(document.body).backgroundColor,
                                    scoped: args.length > 0,
                                    // `modalOpen` is the live control for the focus-trap exception: axe
                                    // raises `focusable-modal-open` only while it believes a modal is
                                    // open, and that exception may not cover a scan where none was.
                                    ...window.__orielScanState(),
                                    // A scan that straddled a dialog's teardown recorded nothing true of
                                    // either state, and this is what names it.
                                    startedWith,
                                    violations: result.violations.map((v) => v.impact + ' ' + v.id),
                                    incomplete: result.incomplete.map((finding) => ({
                                        id: finding.id,
                                        impact: finding.impact,
                                        help: finding.help,
                                        count: finding.nodes.length,
                                        // Every node: a cap let excused nodes (the shell's scrolled off
                                        // navigation items) fill the record and hide the rest from the gate.
                                        nodes: finding.nodes.map((node) => ({
                                            target: node.target.join(' '),
                                            html: (node.html || '').slice(0, 240),
                                            place: place(node.target),
                                            checks: []
                                                .concat(node.any || [], node.all || [], node.none || [])
                                                .map((check) => ({
                                                    id: check.id,
                                                    message: check.message,
                                                    messageKey: (check.data && check.data.messageKey) || null,
                                                    data: check.data || null,
                                                })),
                                        })),
                                    })),
                                }),
                            });
                        } catch (error) {
                            // The recorder must never change a scan's outcome.
                        }

                        return result;
                    };
                };

                // axe-core assigns `window.axe` before it defines `run`, so the wrap happens on the
                // first read that finds `run`, which every scan's own `window.axe.run` call is.
                let axe = window.axe;

                Object.defineProperty(window, 'axe', {
                    configurable: true,
                    get: () => (wrap(axe), axe),
                    set: (value) => { axe = value; },
                });
            })();
        </script>
        @endverbatim
        @endenv

        {{-- Inline style to set the HTML background color based on our theme in app.css --}}
        <style>
            html {
                background-color: oklch(1 0 0);
            }

            html.dark {
                background-color: oklch(0.145 0 0);
            }
        </style>

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        @fonts

        @vite(['resources/css/app.css', 'resources/js/app.ts', "resources/js/pages/{$page['component']}.vue"])
        @foreach (\App\Support\LazyChunkPreloads::for($page) as $chunk)
            <link rel="modulepreload" href="{{ $chunk }}">
        @endforeach
        <x-inertia::head>
            <title>{{ config('app.name', 'Laravel') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        {{-- The themed wrapper an app redefines tokens on. display: contents keeps it out of the layout,
             and #oriel-overlays inside it is where createOriel({ teleportTo }) sends dialogs, popovers,
             menus and selects on a page that opts in with ?overlays=wrapper, so they inherit the wrapper's tokens instead of the body's. --}}
        <div id="oriel-theme" style="display: contents">
            <x-inertia::app />
            <div id="oriel-overlays"></div>
        </div>
    </body>
</html>
