# oriel-playground

A Laravel, Inertia v3, and Vue 3 app that dogfoods Oriel end to end. Controllers build an `Envelope` from the PHP builders and `Inertia::render` a thin page that hands it to `OrielRenderer`.

## Read first
- The ADRs and fixtures in the sibling `../oriel` repo. Fixtures are the spec. Never edit them or the protocol schema to make something pass. Stop and ask.

## Tools
Use the context7 MCP first for library documentation (Filament, shadcn-vue, reka-ui, Inertia, vue-sonner, spatie). Use the web only for what context7 cannot serve, such as GitHub source trees and live demo sites.

## Standing rules (project brief)
3. Any UI-affecting change ships with two verification layers before the report: (a) Pest browser tests in the playground covering the behaviour (the automated regression net), and (b) an agent-browser visual self-review in light and dark with a critical composition review and fixes applied (the design judgment). Neither substitutes for the other. Only irreducible judgment calls escalate.
4. Work directly on `main`. Never branch. Commit in logical units. Never push.
5. Features ship with their docs, and any change that closes or moves a Filament parity gap updates the matching row(s) in `../oriel/docs/filament-parity.md` (the parity report lives in the core repo) in the same session.

## Checkpoint protocol and breaking changes (2026-07-17, protocol v3)

Group design decisions that need the maintainer by dependency and resolve them in rounds. Open the checkpoint with the round plan (how many rounds, which decisions in each) so the full decision surface is visible up front. Within a round, batch every decision that does not depend on an unanswered one; across rounds, ask serially and adapt each later round to the earlier verdicts. Each decision is a question with two or three labelled options, a one line trade off each, and a recommendation to elect. A sub question a verdict leaves open is restated once next round, then defaulted to the recommendation and recorded in the ADR. Additive stays the default before 1.0; a superior conflicting design is presented as a labelled BREAKING option (what breaks, migration cost, ADR plan) with Filament v5 shape as the tiebreaker, never executed silently. Full policy in `../oriel/docs/adr/0016-internal-architecture-conventions.md` (amendment 2026-07-17, protocol v3).

## Green bar (all pass before any report)
- `composer test` (clears config, then Pint check, PHPStan, and Pest, excluding the Browser suite), `npm run build`, `npm run types:check` (vue-tsc), `npm run lint:check` (eslint).
- `npm run lint:check` (`eslint .`) now completes. The crash was `@vue/eslint-config-typescript`'s `groupVueFiles()` crawling `**/*.vue` at config-load into oriel's Testbench self-symlink vendor loop (reachable through the `vendor/oriel/oriel` composer path-repo symlink), not ESLint's own target walk; the `ignores` array cannot prevent it (absolute vs relative pattern mismatch upstream). Fixed by `configureVueProject({ rootDir: 'resources/js' })` in `eslint.config.js`, which scopes the crawl to app source.
- `composer test:browser` (Vite build, then the Pest browser suite in `tests/Browser`) green before any report that touched a rendered page. Every page test asserts `assertNoAccessibilityIssues()` (axe, serious level) in both modes, per the ADR-0009 amendment, so a contrast regression fails the suite. See the testing layers in `../oriel/docs/adr/0009-testing-strategy.md`.
- Axe scans target the open, settled state of a widget, never a transition, and cover dark mode and non-default widget states, not just the light default render. A transition in either direction briefly flashes a contrast artifact: a mid-close dismissal (for example the column manager dropdown part-way through dismissal), and equally a mid-open fade-in, whose partial opacity blends the content toward the background (the vendored calendar's day text failed contrast this way until the scan settled). Assert accessibility only after a widget has opened and settled, which in practice means opening it under `withoutMotion` so there is no transient to race. Exercise the states a user actually reaches: a widget's non-default render (for example a DatePicker's `native(false)` calendar, not only the default native input) open in dark mode is its own axe target, since a default-only scan never sees it.
- The host owns its token contrast: `--destructive` is tuned here (both modes) because the vendored reka-nova destructive is a soft text treatment and the stock red failed axe; `@oriel/vue3/oriel.css` supplies the reka variants, the content-scan path, and the `success` / `warning` / `info` palette in one import (ADR-0010).

## Session baseline (lean, 2026-07-21)

A session's baseline is that HEAD equals origin/main and the latest CI run on origin is green, both confirmed read-only through gh. Local suites do not run at session start to prove a baseline. Two exceptions only: a repo with unpushed commits runs its local suite once at session start, and a session that will touch UI runs the playground browser suite lazily, immediately before the first UI-affecting change. Mid-session red attribution compares against the session-start commit on demand (stash the in-progress work), never via pre-runs. The end-of-session full green remains the completion bar.

The Cowork in-app browser pane is approval-blocked on *.test, so the rule 3 visual self-review runs on agent-browser; the capability table is retired to a one-line sanity check when a genuinely new surface appears.

## Continuous integration

CI mirrors the local green bar. A local green that fails CI is a CI bug to fix, not a gate to skip. The workflows recreate the three repos as sibling subdirectories of the runner workspace (playground in its own subdir, plus `oriel` and `oriel-vue3` beside it), so the committed `../oriel` composer path repo and the `file:../oriel-vue3` npm link resolve on CI exactly as they do locally, with no manifest changes and no `composer.local.json`.

Cross-repo access (ADR-0023 D3 amendment): `orielphp/oriel` and `orielphp/vue3` are private, so the default `GITHUB_TOKEN` cannot read them. The `token: ${{ secrets.ORIEL_CHECKOUT_TOKEN || github.token }}` fallback on every cross-repo checkout resolves to a fine-grained read-only PAT (Contents: Read on both siblings) set as the `ORIEL_CHECKOUT_TOKEN` secret, at the repository or org level; with it the workflows pass, and no workflow edit is needed to add, rotate, or remove the secret. The self-checkout keeps using the default token, which reads this repo's own private contents.

Push order across the repos: `oriel` first, then `oriel-vue3`, then this playground, because CI checks out sibling `main`s at run time, so a stale sibling can red a run that was green locally. On such a red, read the sibling SHAs the run checked out before treating it as a regression, then re-run once the siblings are consistent (ADR-0023 amendment 2026-07-18).

## Linked-package quirks (the renderer is `file:../oriel-vue3`)
- Consumers use the built `dist`, never `src`. After changing renderer source, rebuild `oriel-vue3` (`npm run build`, or `npm run dev` for watch) before the playground sees it.
- When `oriel-vue3`'s own `package.json` dependencies change, re-run `npm install` here so the `file:` link re-resolves. A rebuild alone is not enough for dependency changes.
- `vite.config.ts` dedupes `vue`, `reka-ui`, `@inertiajs/vue3`, `vue-sonner` across the app and the linked renderer. A second `@inertiajs/vue3` instance breaks `useForm`'s page context. Any new shared renderer dep may need adding here.
- New Inertia page: add it to the `null` layout switch in `resources/js/app.ts` (public Oriel pages have no auth user), and `npm run build` if the dev server is not running.
- PHPStan caches its analysis per file. After editing linked package sources (the `../oriel` symlink, or a rebuilt `../oriel-vue3`), the cache can serve stale results for the `app/` files that reference the changed core symbols, so `composer types:check` reports outdated errors or a false green. Clear the cache first with `php85 vendor/bin/phpstan clear-result-cache` (the dedicated subcommand, there is no clear flag on `analyse`), then re-run `composer types:check`.

## Environment
- PHP 8.5 only. Herd serves the site at `http://oriel-playground.test`. Do not use `artisan serve`.
- Invocation (pest, artisan, composer, vite): the goal is that every command resolves PHP 8.5. Preferred form is to ensure the shell's `php` already points at 8.5 (`php -v` reports 8.5.x, since Herd's `php` symlinks to `php85` on this machine) and then run the tools bare: `composer test`, `php artisan ...`, `vendor/bin/pest`. If a shell's default `php` is not 8.5, invoke the binary directly under `php85`: `php85 vendor/bin/pest`, `php85 artisan ...`, `php85 vendor/bin/phpstan analyse`. Do not write `php85 composer ...`: Composer is a phar, so `php85` treats `composer` as a missing script path and fails with `Could not open input file: composer`. Use bare `composer ...` under a 8.5 `php`, or `php85 "$(which composer)" ...`. `npm run build` and `npm run dev` shell out to `php` through the wayfinder Vite plugin, so the same 8.5 `php` requirement applies to Vite builds (prepend a shim dir where `php` points at `php85` if the default is older).
- Browser tests use the Pest browser plugin driving Playwright. Install the browser binaries once with `npx playwright install`. `composer test:browser` builds assets first so the suite runs against real built output, and it is kept out of plain `composer test` for speed.
