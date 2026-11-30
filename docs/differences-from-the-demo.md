# Deliberate differences from the Filament demo

The showcase rebuilds the resources and pages of the Filament demo (https://demo.filamentphp.com, source at filamentphp/demo). Where it differs on purpose, the maintainer decided so; later audits mark these lines DECIDED and do not raise them again. The round 17 audit (2026-11-30) lists each checklist line it covers.

## Decided by the maintainer

- The product form keeps its Product type radio, its five dimension fields (weight, volume, height, width, depth) and its Currency prices with a "$" prefix, where the demo's form draws neither the type nor the dimensions and its prices are plain numbers ("Keep the extras", 2026-11-30). See `app/Resources/Shop/ProductResource.php`.
- The shell keeps its top bar, so the notifications bell sits there rather than in a sidebar footer ("Keep the top bar", 2026-11-28).
- The theme choice is one cycling button, not the demo's three light, dark and system radios in the user menu (2026-11-30).
- The playground has no sign in for now: no `/login` page, no Sign out, and the welcome page's account card greets a guest with Log in. A guest's bell opens the notifications page; the slide over draws for a reader chosen with `?as=` in local and testing (recorded before round 12).
- No second panel and no tenancy, so the demo's `/app` panel and its "New team" registration are left out (recorded before round 12).
- No vendor theme panel: the demo's floating "Switch theme" button sells paid themes and is left out (recorded before round 12).
- Delete and Delete selected delete for real, where the demo stubs them with a "Now, now, don't be cheeky..." toast (recorded in round 15).
- The pages the showcase does not repeat stay as the Components group of the sidebar, after Shop, HR, Projects and Blog ("Keep a Components area", 2026-11-30).

## Agreed stand ins

- Media: the demo keeps product images and post covers in Spatie Media Library; the playground keeps file paths on the public disk, drawn by FileUpload, ImageColumn and ImageEntry. The seeded product images are drawn in their category's colour, which is why the Shop category form has an extra Colour field.
- Tags: the demo's post tags use Spatie Tags; the playground keeps them as a JSON list in a TagsInput.
