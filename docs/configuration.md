---
description: 'Every key under odiseo_sylius_theme_editor, with its default.'
---

# Configuration reference

For developers: every key under `odiseo_sylius_theme_editor`. To add something of your own, start with
[Extending](extending.md), which has complete examples.

Everything the editor offers is configuration. What the plugin
ships is in [`config/app/`](https://github.com/odiseoteam/sylius-theme-editor-plugin/tree/master/config/app), and yours is merged with it by key: declare only what you
add or change.

```yaml
# config/packages/odiseo_sylius_theme_editor_plugin.yaml
imports:
    - { resource: "@OdiseoSyliusThemeEditorPlugin/config/config.yaml" }

odiseo_sylius_theme_editor:
    pages:
        # ...
```

Every `label`, option and default text can be a translation key or plain text.
Every `icon` is a [Symfony UX icon](https://ux.symfony.com/icons), such as `tabler:photo`.

## `pages`

The pages that can be edited, by code.

| Key | Default | |
|---|---|---|
| `label` | required | |
| `hook` | required | The hook that renders the content of the page |
| `route` | required | Its route, used for the preview |
| `resource` | `null` | `product`, `taxon` or `page`, when the page shows one. Its route receives the `slug` |
| `icon` | `tabler:file` | |

## `groups`

`header` and `footer`, each with a `label` and a `hook`. They are edited next to every page.

## `core_sections`

The sections Sylius or a plugin already ships, by hook and by name. They are edited without being
declared here: this gives them a better label, and settings.

| Key | Default | |
|---|---|---|
| `label` | required | |
| `icon` | `null` | |
| `accepts_sections` | `false` | Whether sections with `nested: true` can be added among its children |
| `fields` | `[]` | See [Fields](#fields) |

## `section_types`

The sections a merchant can add, by code.

| Key | Default | |
|---|---|---|
| `label` | required | |
| `category` | `Other` | Groups them in the picker |
| `icon` | `tabler:section` | |
| `template` | `null` | The Twig template, or |
| `component` | `null` | the Twig component that renders it |
| `props` | `[]` | Fixed props of the component |
| `root` | `true` | Whether it can be added to a page, the header or the footer |
| `nested` | `false` | Whether it can be added inside a section that accepts them |
| `fields` | `[]` | See [Fields](#fields) |
| `blocks` | `[]` | Block types it can hold. `['*']` for all of them |
| `preset_blocks` | `[]` | The blocks a new one starts with: `{ type, values, blocks }` |

## `block_types`

The blocks, by code.

| Key | Default | |
|---|---|---|
| `label` | required | |
| `template` | required | |
| `category` | Basic | |
| `icon` | `tabler:square` | |
| `fields` | `[]` | See [Fields](#fields) |
| `blocks` | `[]` | Block types it can hold |
| `child_only` | `false` | Offered only inside the blocks that list it |
| `preset_blocks` | `[]` | |

## `sources`

The data a text can be connected to, by the `resource` of the page.

```yaml
sources:
    product:
        label: 'Product'
        fields:
            name: { label: 'Name', type: text, path: name }
```

`path` is a [property path](https://symfony.com/doc/current/components/property_access.html) of the
resource. `type` is `text` or `richtext`.

## `theme_settings`

Groups of fields for the whole shop. These ones change the shop: `logo`, `logo_width`, `favicon`,
`font_body`, `font_heading`, `base_size`, `heading_weight`, `radius` and `page_width`. One you add is
stored and edited the same way, and it is up to you to use it: read it with
`LayoutProviderInterface::getThemeSettings()`.

| Key | Default | |
|---|---|---|
| `label` | required | |
| `fields` | `[]` | See [Fields](#fields) |
| `styled` | `true` | Whether a [style](#theme_presets) sets its fields. `false` for the logo |

## `color_schemes`

The schemes a section picks from, by code. `default` is the page itself: its colors are stored under
`background`, `text` and `primary`. The colors of the others, as
`scheme_<code>_background` and so on.

```yaml
color_schemes:
    night:
        label: 'Night'
        colors: { background: '#0b1020', text: '#f1f5f9', primary: '#a78bfa' }
```

`colors` are what a scheme shows until the merchant changes them, as `#rrggbb`. A code is lowercase
letters, digits and underscores.

## `fonts`

The fonts of the text and the headings, by code.

| Key | Default | |
|---|---|---|
| `label` | required | |
| `family` | `null` | The CSS `font-family`. `null` keeps the one of the shop |
| `weights` | `null` | The weights the files have, in quotes: `'400'`, or a range such as `'100 900'` |
| `files` | `[]` | woff2 files by subset, `latin` and `latin-ext`: asset paths or addresses |

A font with files declares the first family of `family`, which has to be quoted, with single or double
quotes: `"'Lora', serif"`. `files` is replaced, not merged: `files: []` takes them out of a font that
ships.
Only the fonts in use are declared in the page, and the browser downloads only the subsets the page
needs. The ten that ship are under the SIL Open Font License, with its text next to each one in
[`Resources/public/fonts`](https://github.com/odiseoteam/sylius-theme-editor-plugin/tree/master/Resources/public/fonts).

## `theme_presets`

The one-click styles, by code.

```yaml
theme_presets:
    night:
        label: 'Night'
        schemes:
            default: { background: '#ffffff', text: '#0b1020', primary: '#6d28d9' }
            dark: { background: '#0b1020', text: '#f1f5f9', primary: '#a78bfa' }
        settings: { font_heading: fraunces, radius: 8 }
```

Applying one sets every field of the groups with `styled: true` and every color of every scheme:
what it leaves out goes back to the shop's own. `schemes` can only name the ones in
[`color_schemes`](#color_schemes), and `null` takes a color out of a style that ships.

## `mcp`

The tools for [AI assistants](ai-assistants.md), which need `sylius/admin-mcp-server-plugin`.

| Key | Default | |
|---|---|---|
| `enabled` | `true` | Whether they are added to the MCP server of the admin. It cannot be an environment variable |

## Fields

A field has a name, a `label`, a `type` and, if it makes sense for it, a `default`.

| Type | Value | Options |
|---|---|---|
| `text` | One line, up to 255 characters | |
| `textarea` | Several lines, up to 2000 characters | |
| `richtext` | HTML with a few tags | |
| `number`, `range` | An integer | `min`, `max`, `step`, `unit` |
| `toggle` | `true` or `false` | |
| `select`, `segmented` | One of the options | `options`: value to label |
| `color` | `#rrggbb` | |
| `color_scheme` | The code of a scheme | The schemes are its options |
| `font` | The code of a font | The fonts are its options, after its own `options` |
| `image` | The address of an image | |
| `link` | A product, category or page, or an address | |
| `url` | An address | |
| `header` | None: a title between fields | |

`target: props` sends the value to the props of a section rendered by a component. By default, or with
`target: settings`, it goes to the configuration of the hookable.

`text`, `textarea`, `richtext`, `image`, `link` and `url` can have a value per language; the others
are the same in all of them. `translatable: true` or `false` changes it for one field. Theme settings
have no languages.

The server checks every value against its field. What does not fit is not stored.
