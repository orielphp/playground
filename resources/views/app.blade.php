<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"  @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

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

        {{-- The axe gate's page-side recorder (ADR pending). The Pest browser plugin
             injects axe-core ahead of every page script and its assertion reads only
             `result.violations`, so every needs-review finding is invisible to the suite
             at every severity. This wraps `window.axe.run` to post the WHOLE result to the
             suite's collector, which applies the gate. It is inert wherever no axe harness
             injected axe, which is every environment but the browser suite. --}}
        @verbatim
        <script>
            (function () {
                if (!window.axe || typeof window.axe.run !== 'function' || window.axe.__orielGateWrapped) {
                    return;
                }

                window.axe.__orielGateWrapped = true;

                const run = window.axe.run.bind(window.axe);

                window.axe.run = async function (...args) {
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
                                // The live control for the focus-trap exception: axe raises
                                // `focusable-modal-open` only while it believes a modal is open, and
                                // that exception may not cover a scan where none actually was.
                                modalOpen: !!document.querySelector('[role="dialog"], [aria-modal="true"], dialog[open]'),
                                violations: result.violations.map((v) => v.impact + ' ' + v.id),
                                incomplete: result.incomplete.map((finding) => ({
                                    id: finding.id,
                                    impact: finding.impact,
                                    help: finding.help,
                                    count: finding.nodes.length,
                                    nodes: finding.nodes.slice(0, 6).map((node) => ({
                                        target: node.target.join(' '),
                                        html: (node.html || '').slice(0, 240),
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
            })();
        </script>
        @endverbatim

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
        <x-inertia::head>
            <title>{{ config('app.name', 'Laravel') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
