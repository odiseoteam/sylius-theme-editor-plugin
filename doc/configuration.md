[← Content pages](content-pages.md) · [Docs index](README.md) · [Extending →](extending.md)

# Configuration reference

Everything the editor offers is configuration, under `odiseo_sylius_theme_editor`. What the plugin
ships is in [`config/app/`](../config/app), and yours is merged with it by key: declare only what you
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

Groups of fields for the whole shop. These ones change the CSS of the shop: `primary`, `background`,
`text`, `font_body`, `base_size`, `heading_weight`, `radius` and `page_width`. One you add is stored
and edited the same way, and it is up to you to use it: read it with
`LayoutProviderInterface::getThemeSettings()`.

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
| `image` | The address of an image | |
| `link` | A product, category or page, or an address | |
| `url` | An address | |
| `header` | None: a title between fields | |

`target: props` sends the value to the props of a section rendered by a component. By default, or with
`target: settings`, it goes to the configuration of the hookable.

The server checks every value against its field. What does not fit is not stored.

---

[← Content pages](content-pages.md) · [Docs index](README.md) · [Extending →](extending.md)
