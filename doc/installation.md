[Docs index](README.md) · [Editing a shop →](editing.md)

# Installation

You need Sylius 2 with its default shop theme, or another one built on Twig Hooks.

## 1. Require the plugin

```bash
composer require odiseoteam/sylius-theme-editor-plugin --no-scripts
```

`--no-scripts` because the container does not build until the configuration of the next step is
there.

Symfony Flex registers the bundle. Without Flex, do it yourself:

```php
<?php
// config/bundles.php

return [
    // ...
    Odiseo\SyliusThemeEditorPlugin\OdiseoSyliusThemeEditorPlugin::class => ['all' => true],
];
```

## 2. Import the configuration and the routes

```yaml
# config/packages/odiseo_sylius_theme_editor_plugin.yaml
imports:
    - { resource: "@OdiseoSyliusThemeEditorPlugin/config/config.yaml" }
```

```yaml
# config/routes/odiseo_sylius_theme_editor_plugin.yaml
odiseo_sylius_theme_editor_shop:
    resource: "@OdiseoSyliusThemeEditorPlugin/config/routes/shop.yaml"
    prefix: '/{_locale}'
    requirements:
        _locale: ^[A-Za-z]{2,4}(_([A-Za-z]{4}|[0-9]{3}))?(_([A-Za-z]{2}|[0-9]{3}))?$

odiseo_sylius_theme_editor_admin:
    resource: "@OdiseoSyliusThemeEditorPlugin/config/routes/admin.yaml"
    prefix: '/%sylius_admin.path_name%'
```

## 3. Update the database

```bash
bin/console doctrine:migrations:migrate
bin/console cache:clear
```

## 4. Wire the assets

The editor is a Stimulus controller of the admin, and the preview is another one of the shop. Like
Sylius' own controllers and the `symfony/ux-*` packages, each ships as an npm package your
application depends on locally. Add them to the ones you already have:

```json
// package.json
{
    "dependencies": {
        "@odiseoteam/sylius-theme-editor-plugin": "file:vendor/odiseoteam/sylius-theme-editor-plugin/assets/shop",
        "@odiseoteam/sylius-theme-editor-plugin-admin": "file:vendor/odiseoteam/sylius-theme-editor-plugin/assets/admin"
    }
}
```

```json
// assets/admin/controllers.json
{
    "controllers": {
        "@odiseoteam/sylius-theme-editor-plugin-admin": {
            "theme-editor": {
                "enabled": true,
                "fetch": "lazy",
                "autoimport": {
                    "@odiseoteam/sylius-theme-editor-plugin-admin/styles/theme-editor.css": true
                }
            }
        }
    }
}
```

```json
// assets/shop/controllers.json
{
    "controllers": {
        "@odiseoteam/sylius-theme-editor-plugin": {
            "theme-editor-preview": {
                "enabled": true,
                "fetch": "lazy",
                "autoimport": {
                    "@odiseoteam/sylius-theme-editor-plugin/styles/theme-editor-preview.css": true
                }
            }
        }
    }
}
```

```bash
yarn install --force
yarn build
```

Both are lazy: administrators download the editor when they open it, and visitors of the shop never
download anything.

Skip the admin one and the editor says that it did not load. Skip the shop one and it opens, but
the preview does not answer: nothing can be selected by clicking on it.

The fonts are served from `public/bundles`. Sylius copies them there when Composer installs the
plugin; if your project does not run that step, run it yourself:

```bash
bin/console assets:install
```

## 5. Open the editor

It is in the admin, under **Store design › Theme editor**. The shop has not changed: it will when
you publish something.

## Updating

Yarn keeps its copy of local packages until their version changes, so after updating the plugin
always run:

```bash
bin/console doctrine:migrations:migrate
bin/console assets:install
yarn install --force
yarn build
```

## Demo content

The plugin adds a demo to the `default` fixtures suite: a logo, a home page with a hero, a highlighted note
on the product page, sections in color schemes, two content pages and one change waiting to be
published. Its texts are in English and in Spanish, which is added to the demo channel.

```bash
bin/console sylius:fixtures:load
```

> [!WARNING]
> Like the rest of the Sylius fixtures, this empties the database first. Never run it in a shop
> with real data.

To load the Sylius fixtures without the demo, remove it from the suite:

```yaml
# config/packages/sylius_fixtures.yaml
sylius_fixtures:
    suites:
        default:
            fixtures:
                theme_editor_layout: false
                theme_editor_page_about_us: false
                theme_editor_page_shipping: false
```

## Uninstalling

Remove what the steps above added and run `composer remove`. The shop renders again as configured in
code. The tables `odiseo_theme_editor_*` and the images in `public/media/theme-editor` stay until you
delete them.

---

[Docs index](README.md) · [Editing a shop →](editing.md)
