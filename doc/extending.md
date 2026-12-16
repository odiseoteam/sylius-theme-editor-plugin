[← Configuration reference](configuration.md) · [Docs index](README.md) · [How it works →](how-it-works.md)

# Extending

Sections and blocks are a Twig template and a few lines of configuration. The examples go in your
application; a plugin does the same with its own namespace.

## A section

A testimonial, with an author and whatever blocks the merchant wants inside:

```yaml
# config/packages/odiseo_sylius_theme_editor_plugin.yaml
odiseo_sylius_theme_editor:
    section_types:
        testimonial:
            label: 'Testimonial'
            category: 'Text'
            icon: 'tabler:quote'
            template: 'theme_editor/section/testimonial.html.twig'
            blocks: ['*']
            preset_blocks:
                - { type: text, values: { text: '<p>The best T-shirt I have ever had.</p>', size: large } }
            fields:
                author: { label: 'Author', type: text, default: 'Jane Doe' }
                background: { label: 'Background', type: color }
```

```twig
{# templates/theme_editor/section/testimonial.html.twig #}
{% set settings = hookable_metadata.configuration %}
<section class="py-6"{% if settings.background is defined %} style="background-color: {{ settings.background }}"{% endif %}>
    <div class="container text-center">
        {% include '@OdiseoSyliusThemeEditorPlugin/shop/section/_blocks.html.twig' with {
            blocks: settings.blocks|default([]),
            context: hookable_metadata.context,
        } only %}
        {% if settings.author|default('') is not empty %}
            <p class="text-body-secondary">{{ settings.author }}</p>
        {% endif %}
    </div>
</section>
```

Clear the cache and it is in **Add section**, with a thumbnail of how it looks. Two things to keep in
mind:

- A setting the merchant emptied is **not defined**. Use `|default()`.
- `default` is the value a new section starts with, not what the template receives when it is empty.

A section can also be a Twig component: set `component` instead of `template`, and give its fields
`target: props`.

## A block

```yaml
odiseo_sylius_theme_editor:
    block_types:
        badge:
            label: 'Badge'
            icon: 'tabler:tag'
            template: 'theme_editor/block/badge.html.twig'
            fields:
                text: { label: 'Text', type: text, default: 'New' }
                link: { label: 'Link', type: link }
```

```twig
{# templates/theme_editor/block/badge.html.twig #}
<div class="te-block">
    <a class="badge text-bg-primary" href="{{ odiseo_theme_editor_link(settings.link|default('')) }}">{{ settings.text|default('') }}</a>
</div>
```

A block receives `settings`, `blocks` and `context`. To hold other blocks, give it `blocks` in the
configuration and include `_blocks.html.twig` in the template, as the section above does.

| | |
|---|---|
| `odiseo_theme_editor_link(value)` | The address a link field points to, in the language of the visitor |
| `value\|odiseo_theme_editor_rich_text\|raw` | The HTML of a rich text field, cleaned |

## Settings for a section that already exists

Any hookable can have settings. This one adds a field to a section of your own hook, whose template
reads `hookable_metadata.configuration.title`:

```yaml
odiseo_sylius_theme_editor:
    core_sections:
        'sylius_shop.homepage.index':
            my_newsletter:
                label: 'Newsletter'
                icon: 'tabler:mail'
                fields:
                    title: { label: 'Title', type: text }
```

## A page

Any page whose content is rendered by a hook can be edited:

```yaml
odiseo_sylius_theme_editor:
    pages:
        stores:
            label: 'Our stores'
            icon: 'tabler:map-pin'
            hook: 'sylius_shop.stores.content'
            route: 'app_stores'
```

The name of the hook has to start with `sylius_shop.`, as every hook of the shop, and it needs at least one
hookable of its own.

## A dynamic source

```yaml
odiseo_sylius_theme_editor:
    sources:
        product:
            label: 'Product'
            fields:
                code: { label: 'Code', type: text, path: code }
```

## Another design per channel

Layouts are stored by a scope, and the scope of a request comes from
[`LayoutScopeResolverInterface`](../src/Scope/LayoutScopeResolverInterface.php): today, one per
channel. Decorate `odiseo_theme_editor.scope.resolver` to store them in another way, and
`odiseo_theme_editor.catalog.provider` to offer other sections in some of them.

---

[← Configuration reference](configuration.md) · [Docs index](README.md) · [How it works →](how-it-works.md)
