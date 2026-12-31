---
description: 'The four steps to install the plugin in a Sylius 2 shop, with or without Flex, plus updating, demo content and uninstalling.'
---

# Installation

For the developer of the shop: four steps, and nothing changes for the visitors until somebody publishes
a design.

You need Sylius 2 with its default shop theme, or another one built on Twig Hooks.

## 1. Require the plugin

```bash
composer require odiseoteam/sylius-theme-editor-plugin --no-scripts
```

With Symfony Flex, the recipe registers the bundle and imports the configuration and the routes. Check that
`config/packages/odiseo_sylius_theme_editor_plugin.yaml` exists. If it does not, the recipe was not applied:
open this and add the files by hand.

<details>
<summary>Without Flex, or when the recipe was not applied</summary>
<br />

Register the bundle, if it is not there yet:

```php
<?php
// config/bundles.php

return [
    // ...
    Odiseo\SyliusThemeEditorPlugin\OdiseoSyliusThemeEditorPlugin::class => ['all' => true],
];
```

And import the configuration and the routes, with the same `prefix` and `requirements` as in your
`config/routes/sylius_shop.yaml`:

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

</details>

> `--no-scripts` because the application does not start until that configuration is there.

## 2. Update the database

```bash
bin/console cache:clear
bin/console doctrine:migrations:migrate
```

It adds four tables, `odiseo_theme_editor_*`, and leaves the existing ones as they are. The migrations are
for MySQL, MariaDB and PostgreSQL.

## 3. Add the assets

The editor is a Stimulus controller for the admin, and its live preview is another one for the shop. Each
is an npm package inside the plugin, like those of Sylius and `symfony/ux-*`. Add these keys to the files
you already have, without the first line, which is the name of the file:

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

Then build them:

```bash
yarn install --force
yarn build
bin/console assets:install
```

For production, `yarn build:prod`. Both controllers load only when they are needed: administrators download
the editor when they open it, and visitors never download either of them. The last command publishes the
fonts that visitors see.

## 4. Open the editor

It is in the admin, under **Store design › Theme editor**. You should see your home page in the middle, and
its sections on the left.

| If | Then |
|---|---|
| It says that it did not load | The admin asset is missing: check `assets/admin/controllers.json` |
| It opens, but clicking on the shop selects nothing | The shop asset is missing: check `assets/shop/controllers.json` |
| Something else | See [Troubleshooting](troubleshooting.md) |

**[Make your first change →](first-steps.md)**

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

![The shop of the demo](/images/shop-home.jpg)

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

Remove what the steps above added, run `composer remove`, and then `yarn install` and `yarn build`. The
shop renders again as configured in code. The content pages stop answering, so remove the links to them.
The tables `odiseo_theme_editor_*` and the images in `public/media/theme-editor` stay until you delete
them.
