[← Configuration reference](configuration.md) · [Docs index](README.md) · [Troubleshooting →](troubleshooting.md)

# How it works

For developers who want to know what happens inside: how a design is stored, applied to the shop and
previewed. Nothing here is needed to use the plugin.

## Storing

A layout is a set of JSON documents, one per **zone**: a hook, or `@theme` for the theme settings.
Each document holds only what differs from the code.

```json
{
    "order": ["hero_x1", "banner", "latest_deals"],
    "sections": {
        "hero_x1": { "type": "hero", "settings": { "height": "large" }, "blocks": [] },
        "latest_deals": { "settings": { "title": "This week's picks" } },
        "banner": { "disabled": true }
    }
}
```

What a language changes goes next to the settings, in sections and blocks, by locale and field:

```json
{ "id": "title", "type": "heading", "settings": { "text": "New season", "size": "display" }, "translations": { "es_ES": { "text": "Nueva temporada" } } }
```

`settings` holds the common value, the one a language without its own shows. The editor writes the
default language of the channel there, unless `translations` already has that language: it happens when
the default one changed, and then that version is edited, because it is what the shop shows. Which
language `settings` was written in is not stored.

They are in `odiseo_theme_editor_layout`, by scope (`channel:WEB`), zone and stage (`live` or
`draft`). The draft holds only the zones that changed. Publishing copies them over the live ones.

What is published is cached in `cache.app` and the cache is cleared on publish, so a page of the shop
runs no query for its layout.

Each document has a **revision**, the hash of its content. The editor sends the zones that changed
with the revision each one was edited from. If it is not the current one, somebody else changed that
zone: nothing is saved, and the answer is a 409 with the current revisions. Publishing sends the
revisions of everything on screen and follows the same rule.

Publishing a draft also writes a **version** in `odiseo_theme_editor_version`, in the same
transaction: a complete copy of what is live, with the date, the name of the administrator and the
zones that changed. It is complete so the old ones, from the 51st on, can be deleted. The first time,
what was live before is written too, without a date, and that one is never deleted. Restoring turns
one into the draft. If there is already a draft, it answers 409 and changes nothing, unless it was told to
replace it. The shop never reads that table.

When an [AI assistant](ai-assistants.md) changes the draft, the one there was before is kept next to
it, in a third stage, `backup`, with the revisions of what the assistant left. While they are the
current ones, its next change is part of the same run; otherwise a person edited in between, and the
draft is kept again. Publishing, discarding or restoring deletes that stage.

## Applying

- `LayoutAwareHookablesRegistry` replaces the registry of Twig Hooks and applies the stored layout to
  the `sylius_shop.*` hooks. With nothing stored it returns what is configured in code.
- `LayoutApplier` hides, sorts, changes the configuration and the props, and creates the added
  sections with their blocks, with the texts of the language of the visitor over the common ones.
- `SectionOrder` merges the stored order with the one in code. A section that a plugin installed
  later stays where its author put it, next to the one that precedes it in code.
- A problem reading the layout is logged, and the shop renders as configured in code.
- `EditorHookRenderer` adds the CSS of the theme settings: Bootstrap variables on `:root` for the
  page, and on a class for each color scheme, `.te-scheme--dark` for example. Only the fonts in use
  are declared.
- Our sections put the class of their scheme themselves. Sylius's are wrapped in it by
  `SchemeHookableRenderer`.
- The logo replaces Sylius's `@SyliusShop/shared/logo.html.twig` through the Twig loader, ahead of
  the shop's own overrides, which stay reachable as `@SyliusShopOriginal`.

## Previewing

The preview is the real shop in an iframe, with a signed token in its address. The token names the
channel, so any channel is previewed from the host of the admin. It expires after two hours, and
every save renews it.

With a token the shop renders the draft and marks every hook, section and block with **HTML
comments** (`<!--te-node:…-->`), so the page is laid out exactly as the published one. The preview
controller draws the selection over them. After a save it asks for the page again and swaps only the
hooks that changed.

Live Components render on requests of their own. Those take the token from the address of the page
they are in.

## Checking what is saved

`DraftNormalizer` goes through what the editor sent with the configuration at hand: it keeps the
zones of the page, the known sections and blocks and the declared fields, each value checked by
`FieldCleaner`. Rich text goes through `RichTextSanitizer`. Everything that writes requires an
administrator and a CSRF token.

What is stored but nothing defines anymore, because a plugin or a piece of configuration is gone, or
because the channel no longer has that language, is not shown in the editor and is not rendered. `UnavailableContent` keeps it in its place when the zone
is saved, so it is back when they are.

An assistant needs to know what the normalizer would drop, so `ChangeSet` checks its changes before,
with `ValueChecker`, and refuses them all with the reasons. What is left goes the way of the editor.

An open editor asks every ten seconds whether the revisions are still the ones it has, and loads the
draft when they are not and nothing is waiting to be saved.

## The code

| | |
|---|---|
| `Scope` | Which layout a request gets |
| `Layout` | Storing, loading and applying |
| `Catalog` | What can be edited, from the configuration |
| `Content` | Links, images, rich text, dynamic sources |
| `Preview`, `Theme` | Tokens, markers and CSS |
| `Editor`, `Controller` | The editor: the state it shows and the drafts it sends |
| `Assistant` | The same for an AI assistant: a compact reading, and lists of changes |
| `Mcp` | The tools, a thin layer over `Assistant` for the MCP server of the admin |

The engine (`Scope`, `Layout`, `Catalog`) knows nothing about the editor, and Deptrac checks it.

---

[← Configuration reference](configuration.md) · [Docs index](README.md) · [Troubleshooting →](troubleshooting.md)
