# oriel-playground

A Laravel, Inertia v3 and Vue 3 app that dogfoods Oriel end to end. Controllers build an `Envelope` from the PHP builders and `Inertia::render` a thin page that hands it to `OrielRenderer`.

@../oriel/docs/agents.md

If rules 1 to 13 are not loaded (worktree or clone without a sibling oriel), read the oriel repository's docs/agents.md first.

## Green bar (all pass before any report)
- `composer test` (config clear, Pint check, Prettier check, PHPStan, ESLint, vue-tsc, vitest in `tests/js`, Pest without the Browser suite) and `npm run build`. Each npm step is also a CI step, so a green `composer test` is the whole non-browser bar.
- `composer test:browser` before any report that touched a rendered page: Vite build, then the whole browser suite under `--parallel` in light and then dark, each followed by `bin/verify-axe-exceptions.php`. Run it whole, both modes. `composer test:browser:serial` is the same without `--parallel`, for bisecting order or shared-state failures.
- Under `--parallel` a worker loads only its own test files, so shared helpers live in `tests/Pest.php` (`tests/Feature/BrowserSuiteIsolationTest.php` fails on a cross-file helper).

## Browser and accessibility testing
- Every page test asserts `assertNoAccessibilityIssues()` (axe, serious level) in both modes. `ORIEL_AXE_MODE=dark` flips every test that does not choose a theme itself.
- Scan the open, settled state of a widget, never a transition: open it under `withoutMotion`. Cover dark mode and non-default widget states (for example a `native(false)` DatePicker calendar), not only the light default.
- The gate fails on axe `incomplete` results at critical and serious too (`Tests\Support\AxeIncompleteGate`, fed by the recorder in `resources/views/app.blade.php`). An exception is keyed on rule, `messageKey` and a node matcher, never a rule alone, and names its mechanism, a falsifier that is a real assertion in this suite, and an expiry. An exception that matches nothing in a run fails `bin/verify-axe-exceptions.php`. Moderate and minor findings go to `docs/axe-incomplete-ledger.md` through `composer axe:ledger`, which needs one light run beside one dark run (ADR-0009 amendments). It refuses to write fewer scans than the committed record; after browser tests were deleted on purpose, a whole light and dark pair passes with `composer axe:ledger -- --accept-narrowing`.
- An open reka `Select` needs `assertOpenOverlayAccessible()`, not the plain assertion: reka hides the rest of the page with `aria-hidden`, a measured false positive for `aria-hidden-focus`. Do not use it for a combobox, which hides nothing; the helper refuses to run where there is nothing to exclude.
- **Asserting a transient.** A defect that lives only while a request is in flight is caught with a delay plus a sampler, never a sleep. `App\Http\Middleware\SlowSubmits` delays write requests after a `?slow=<ms>` GET (allowlisted to `local` and `testing`). A 40ms `setInterval` records the property, the assertions run over the recording, and they first assert that samples were taken while in flight. Worked example: `tests/Browser/OrielRetireOnEditTest.php`.
- The host owns its token contrast: `--destructive` is tuned here in both modes; `@orielphp/vue3/oriel.css` supplies the variants, content scan and `success`/`warning`/`info` palette (ADR-0010).

## Linked packages (`oriel/oriel` and `@orielphp/vue3`)
- The committed manifests install both from Packagist and npm; `composer dev:link` symlinks `../oriel` and `../oriel-vue3` over them and `composer dev:unlink` restores the registry copies. Check the link state with `[ -L vendor/oriel/oriel ]` before you test unreleased core or renderer changes.
- The playground consumes the renderer's built `dist`. Rebuild `oriel-vue3` after renderer changes. `composer install` and `npm install` can put a registry copy back, so link again after them.
- `vite.config.ts` dedupes `vue`, `reka-ui`, `@inertiajs/vue3` and `vue-sonner` across app and renderer (a second Inertia instance breaks `useForm`). A new shared renderer dep may need adding.
- A new Inertia page goes in the `null` layout switch in `resources/js/app.ts`.
- After linked-package changes PHPStan can serve stale results. Run `php vendor/bin/phpstan clear-result-cache`; if a linked method signature changed, also delete Larastan's container cache: `rm -rf "$(php -r 'echo sys_get_temp_dir();')/phpstan"`.
- `eslint.config.js` scopes the Vue crawl with `configureVueProject({ rootDir: 'resources/js' })`, because the linked core symlink otherwise leads into an endless vendor loop.

## Continuous integration
Each workflow first installs, builds and boots the playground alone from the registries, then checks out the newest `main` of core and renderer beside it and runs `composer dev:link`, so the rest of the job tests unreleased changes. All three repositories are public, so no checkout needs a secret. `tests.yml` runs a checks lane (types, feature and unit) beside the browser suite split into three `--shard`s, balanced by `tests/.pest/shards.json`; refresh it from the `shards` artifact of a `browser-full.yml` run when the suite changes shape (a local `--update-shards` records this machine's ratios). `browser-full.yml` (manual only) runs the whole suite unsharded in light and in dark, each followed by `bin/verify-axe-exceptions.php`; `tests/Feature/BrowserShardsTest.php` pins the shards.json keys to the browser test classes.
