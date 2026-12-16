# Sylius Theme Editor

A visual theme editor for Sylius 2: the merchant reorders, hides, configures and adds sections and blocks on the shop pages, changes the global theme settings, sees every change live and publishes it. No template editing, no cache clearing.

![Editor](doc/images/editor-three-columns.jpg)

The previous version (two columns, no blocks) is kept in the `v0.1-vanilla-editor` tag.

## What the editor does

Admin → Store design → Theme editor.

- **Three columns.** Section tree on the left, the real shop in the middle and the settings of the selected element on the right.
- **Eight pages.** Home, product, category, cart, content page, login, registration and contact. Pages that show a resource are previewed with the product, category or page picked above the tree.
- **Groups.** Header and footer (shared by every page) plus the page template.
- **Sylius sections, editable up to three levels deep.** On the product page, the name, price, buy button and description can be reordered and hidden.
- **Nested blocks.** Heading, text, button, image, icon, video, group, accordion, divider and spacer. A group is a container (direction, columns, gap, background, border) that holds other blocks, up to four levels deep.
- **New sections.** Hero, rich text, image with text, custom section (empty, to be built with blocks), columns, FAQ, product list and spacer.
- **Content fields.** Rich text (bold, italic, underline, links, lists, headings), image with a library and file upload, and link with a search over products, categories and pages. Links are stored as references and resolved in the visitor's locale.
- **Dynamic sources.** In the product, category or page template, a text can be connected to a piece of data of the resource (name, description, content) instead of a fixed value.
- **Actions on blocks and sections.** Duplicate, rename, copy, paste, hide and remove, from the ⋯ menu or with shortcuts. Dragging reorders siblings and moves a block into another container.
- **Preview.** Hover highlight, labelled selection, floating toolbar and click to select. On desktop it never goes below 1200 px: it is scaled down instead.
- **Theme settings.** Colors, typography, button radius and page width.
- **Undo and redo, keyboard shortcuts, mobile view, page picker.**
- **Save** publishes the draft of the whole theme; **Discard changes** deletes it.

## Content pages

Admin → Store design → Pages. Each page has a code, and a title, slug and body per locale, and is published at `/{locale}/pages/{slug}`. The text is written in the admin and the layout (the sections around the title and the body) is built in the editor, with one template shared by all the pages.

## How it works

- `LayoutAwareHookablesRegistry` replaces the `HookablesRegistry` of Twig Hooks and applies the stored layout to every `sylius_shop.*` hook.
- `DbalLayoutProvider` reads everything in **one** query per request. The theme settings are one more row (hook `@theme`).
- `LayoutApplier` changes the priority, hides, merges `configuration` and `props`, and creates the added sections with their block tree (`Block`).
- Blocks get their settings through `odiseo_theme_editor_block_settings()`, which fills in the fields connected to a dynamic source (`SourceResolver`). Links go through `odiseo_theme_editor_link()` and rich text through `RichTextSanitizer`, which keeps only a few tags.
- `EditorHookRenderer` adds the theme CSS to the shop. In preview it marks hooks and sections with **HTML comments** (`<!--te-node:…-->`), so the DOM does not change and the page looks exactly as it does when published.
- `assets/preview/bridge.js` draws the overlays over those ranges and, after each save, requests the same page again and replaces only the hooks that changed.
- The preview requires a signed token that expires. The admin endpoints check a CSRF token and the draft is normalized on the server (`DraftNormalizer`, `FieldCleaner`).
- Everything is configuration (`config/config.yaml`): pages, groups, dynamic sources, section and block types (with `blocks: ['*']` a container accepts any block), fields, labels of the Sylius sections and theme settings.
- Uploaded images are stored in `public/media/theme-editor`.
- The texts come from `translations/`. The editor uses the locale of the admin user; the labels in the configuration are translation keys (a text without a translation is shown as written).

## Running it

It uses the vendor directory copied from `sylius-brevo-plugin` (Sylius 2.3.0). Shop at http://localhost:8095/en_US/, admin at http://localhost:8095/admin (user from the Sylius fixtures).

```bash
export DOCKER_USER="$(id -u):$(id -g)" ENV=dev
docker compose up -d
docker compose exec php sh -c 'vendor/bin/console doctrine:database:create -n --if-not-exists && vendor/bin/console doctrine:migrations:migrate -n && vendor/bin/console sylius:fixtures:load -n'
```

## Tested (2026-11-17)

| Test | Result |
| --- | --- |
| The eight pages load in the editor with preview and markers | OK |
| Picking the preview product and connecting a heading to the product name | OK |
| Category dynamic source; a source of another page is rejected | OK |
| Custom section with a horizontal group holding an image and a text | OK |
| Dragging a block into a group | OK |
| Duplicating, renaming, copying and pasting a block | OK |
| Rich text: bold and paragraphs; `<script>` and `javascript:` filtered out | OK |
| Uploading an image and picking it from the library; fake file and upload without CSRF rejected | OK |
| Link to a product stored as a reference and resolved to its URL | OK |
| Creating a content page in the admin and viewing it in the shop | OK |
| Public shop without draft blocks, markers or editor script | OK |
| Every editor text translated | OK |
| phpunit (44 tests), phpstan at max level, ecs, container, Twig and YAML lint | OK |

## Pending

- Layout per channel and locale; block content is not localized yet.
- JS as Stimulus controllers built with Encore (it is inlined today).
- Several templates per resource type (assigning a different template to a given product or page).
- Images with cropping and Liip Imagine variants; deleting images from the library.
- Product blocks (price, variants, buy buttons) as standalone blocks.
- Live Components (cart, product summary) re-render without the token: inside the preview they show the published layout until the next refresh.
- Version history and scheduled publishing.
- Sections can be added inside a Sylius section only where it is enabled (`accepts_sections`), because it depends on the markup of the parent.
- The test application does not boot in `prod`, so there are no `prod` measurements.
