# Oriel playground

A Laravel, Inertia v3 and Vue 3 app that dogfoods Oriel end to end. Controllers build an `Envelope` from the PHP builders and hand it to the renderer, so every shipped capability has a page here and a test that drives it.

It needs two sibling checkouts beside it: `oriel` (the PHP package, the protocol, the ADRs and the fixtures) and `oriel-vue3` (the renderer, linked as `file:../oriel-vue3`). The three repos sit in one parent directory.

Run it with PHP 8.5:

```bash
composer setup
npm run build
php8.5 vendor/bin/pest
```

The browser suite builds the assets first and drives Playwright: `composer test:browser`. To reproduce a CI-only browser flake, run the suite in the 2-CPU Linux container that `dev/ci-repro/Dockerfile` builds; its header carries the commands. `CLAUDE.md` holds the standing rules and the environment notes.

The Shop domain's schema and enum cases follow the Filament demo (MIT), https://github.com/filamentphp/demo. `php artisan db:seed` fills it, product images included: they are written to the public disk and served through the `public/storage` link that `composer setup` creates (`php artisan storage:link` on an older checkout), at the `APP_URL` in `.env`, so set that to the address you browse.

Licensed under the MIT licence, as the other two repos are.
