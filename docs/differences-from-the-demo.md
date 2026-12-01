# Deliberate differences from the Filament demo

The showcase rebuilds the resources and pages of the Filament demo (https://demo.filamentphp.com, source at filamentphp/demo). Where it differs on purpose, the maintainer decided so; later audits mark these lines DECIDED and do not raise them again. The round 17 audit (2026-11-30) lists each checklist line it covers.

## Decided by the maintainer

- The product form keeps its Product type radio, its five dimension fields (weight, volume, height, width, depth) and its Currency prices with a "$" prefix, where the demo's form draws neither the type nor the dimensions and its prices are plain numbers ("Keep the extras", 2026-11-30). See `app/Resources/Shop/ProductResource.php`.
- The shell keeps its top bar, so the notifications bell sits there rather than in a sidebar footer ("Keep the top bar", 2026-11-28).
- The theme choice is one cycling button, not the demo's three light, dark and system radios in the user menu (2026-11-30).
- Signing in is optional ("Optional sign in", 2026-11-30). The demo sends every visitor to `/login`; the playground stays open to guests and offers the demo's Sign in page at `/login` (`app/Pages/LoginPage.php`, core's `SimplePage`) with the demo's account filled in (Demo User, `demo@example.com` in place of the demo's own domain address (2026-12-01), `demo.Filament@2021!`, seeded by `database/seeders/DemoUserSeeder.php`). A guest keeps a Sign in row where the demo draws the user menu, returning to the page it was followed from, the welcome page's account card greets the guest with Sign in, and a guest's bell opens the notifications page. A signed in reader gets the demo's user menu with Sign out, the notifications slide over and core's account widget (initials, name and Sign out) on the welcome page. The user menu keeps a Profile item linking the Components area's profile page, where the demo's menu has no profile link ("Keep it", 2026-12-01). The guest's Sign in link carries the page it was followed from as a same site `?redirect=` path, where the demo's panel remembers the intended url in the session ("Keep it", 2026-12-01). The account widget and the user menu draw the reader's initials, which Oriel draws itself, where v5 asks an avatar provider (by default ui-avatars.com) for an image: Filament's `HasAvatar` and its avatar providers are not ported, an application passes `avatarUrl` itself, so no reader's name goes to an outside service ("Keep Oriel's", 2026-12-01).
- No second panel and no tenancy, so the demo's `/app` panel and its "New team" registration are left out (recorded before round 12).
- No vendor theme panel: the demo's floating "Switch theme" button sells paid themes and is left out (recorded before round 12).
- Delete and Delete selected delete for real, where the demo stubs them with a "Now, now, don't be cheeky..." toast (recorded in round 15).
- Under a search or a filter that matches nothing, a list keeps Oriel's empty state, "No records match" with its reset, where v5 repeats the list's own empty heading ("No products", "No orders", "No employees"); the true empty heading is v5's. Core records it in ADR-0012 D6 ("Keep Oriel's", 2026-11-30).
- The global search field's hint reads "⌘K" where v5 5.9.0 draws "⌘+K", as core's ADR-0071 records (2026-11-30).
- The Laravel starter kit's account pages stay as they are: register, password reset, two factor authentication, passkeys, email verification, the settings pages and `/dashboard`, none of which the demo has ("Keep all", 2026-12-01). They are not removed, closed or restyled, and later audits do not raise them.
- The pages the showcase does not repeat stay as the Components group of the sidebar, after Shop, HR, Projects and Blog ("Keep a Components area", 2026-11-30).

## Agreed stand ins

- Media: the demo keeps product images and post covers in Spatie Media Library; the playground keeps file paths on the public disk, drawn by FileUpload, ImageColumn and ImageEntry. The seeded product images are drawn in their category's colour, which is why the Shop category form has an extra Colour field.
- Tags: the demo's post tags use Spatie Tags; the playground keeps them as a JSON list in a TagsInput.
