# Oriel playground

The playground is a Laravel, Inertia v3 and Vue 3 application that dogfoods Oriel end to end. Pages build their tree with Oriel's PHP builders and hand it to the Vue renderer, so every shipped capability has a page here and a test that drives it.

## What it shows

The sidebar holds two things.

The showcase rebuilds the Filament demo (https://demo.filamentphp.com, source at filamentphp/demo, MIT) with the same resources and pages: the Welcome page with its features overview, the Shop and HR dashboards, the Shop group (Products, Orders, Customers, Brands, Product Categories), the HR group (Employees, Departments, Leave Requests, Expenses), the Projects group (Projects, Tasks, Timesheets) and the Blog group (Posts, Post Categories, Authors). The styling and placement may differ from the demo's; the features are meant to match. Its schema and enum cases follow the demo.

The Components group, last in the sidebar, holds the `oriel-*` pages: smaller pages that each exercise one family of Oriel components (tables, forms, actions, layout, the shell).

The differences from the demo that are there on purpose are listed in `docs/differences-from-the-demo.md`.

## Running it

It needs PHP 8.5, Composer and Node 22. A fresh clone installs both Oriel packages from the registries: `oriel/oriel` (the PHP package) from Packagist and `@orielphp/vue3` (the renderer) from npm.

```bash
composer setup
composer dev
```

`composer setup` installs the composer packages, copies `.env.example` to `.env` when there is none, generates the key, links `public/storage`, runs the migrations, then installs and builds the npm packages. `composer dev` runs `php artisan dev`, which starts the development processes. `npm run build` builds the assets again on its own.

The database is SQLite (`database/database.sqlite`), and the showcase runs on SQLite only: its migrations use the SQLite NOCASE collation and virtual generated columns. `php artisan db:seed` fills it: the Components pages' users, projects, notifications, settings and saved views, then the shop, HR, projects and blog, product images included. The images are written to the public disk and served through the `public/storage` link at the `APP_URL` in `.env`, so set that to the address you browse. To reset the data, `php artisan migrate:fresh --seed` drops every table and seeds again; it deletes whatever you changed.

The pages are public and signing in is optional. `/login` signs in the demo's account, `demo@example.com` with the password `demo.Filament@2021!`, which the Sign in page fills in as the demo's does; a signed in reader gets the user menu with Sign out, the notifications slide over and the welcome page's account card. The seeder creates that account (`php artisan db:seed --class=DemoUserSeeder` adds it to a database seeded before it existed). A database seeded before 2026-12-01 holds the account under its old address; `php artisan migrate:fresh --seed` rebuilds it with the new one. A query string `?as=<email>` also chooses a reader, without signing in, for the per record authorization and the notifications slide over, in the `local` and `testing` environments only.

## Developing Oriel

To run the playground against local changes, clone `oriel` and `oriel-vue3` into the same parent directory, build the renderer (`npm install && npm run build` in `oriel-vue3`), install the playground as above, then link the checkouts.

```bash
composer dev:link
composer dev:unlink
```

`composer dev:link` replaces `vendor/oriel/oriel` and `node_modules/@orielphp/vue3` with symlinks to the sibling checkouts, and `composer dev:unlink` restores the registry copies. Neither changes a tracked file. The playground uses the renderer's built `dist`, so build `oriel-vue3` again after a change there. A `composer install`, `composer update` or `npm install` can put a registry copy back, so run `composer dev:link` again afterwards. Dependencies that only an unreleased checkout declares are not installed in the playground.

CI installs from the registries first, then links the newest `main` of both repositories and runs the suite.

## Tests

Tests are written at the lowest layer that can prove a property. What the server sends or does is a Pest feature test in `tests/Feature` (with a few in `tests/Unit`). A browser test in `tests/Browser` is written only for what needs a real browser: computed geometry and paint, focus and keyboard, the request the client really sends, a state that exists only while a request is in flight, and an accessibility scan of a drawn state.

```bash
composer test
composer test:browser
```

`composer test` clears the config, checks Pint, Prettier and PHPStan, then runs every suite but the browser one. The non browser suite alone, in parallel, is `vendor/bin/pest -p --exclude-testsuite Browser`. `npm run lint:check` and `npm run types:check` check the TypeScript and Vue files.

What a playground Vue component draws from its props, and what `resources/js/app.ts` registers, is a vitest test in `tests/js`, run by `npm run test:js` (happy-dom, against the renderer's built dist, as the app's build resolves it). CI runs it in the checks lane.

`composer test:browser` builds the assets, then runs the whole browser suite in parallel in light mode and again in dark mode (`ORIEL_AXE_MODE`), each followed by `bin/verify-axe-exceptions.php`. Every page test runs an axe scan at the serious level in both modes. The gate also fails on axe incomplete results at critical and serious, apart from documented exceptions, each keyed on its rule, message and node and naming the assertion that would show it wrong; an exception that matches nothing in a run fails the check. Moderate and minor incomplete results are recorded in `docs/axe-incomplete-ledger.md` by `composer axe:ledger`, from one light run beside one dark run. `composer test:browser:serial` is the same without parallel workers, for bisecting order dependent failures.

A CI only browser failure can be reproduced in the two CPU Linux container that `dev/ci-repro/Dockerfile` builds; its header carries the commands. `CLAUDE.md` holds the standing rules for working here.

## Licence

MIT, as the other two repositories are.
