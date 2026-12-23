# Documentation

Edit the colors, the typography and every page of a Sylius shop from the admin.
Back to the [project README](../README.md).

## Getting it running

| | |
|---|---|
| [Installation](installation.md) | Composer, configuration, assets and database |
| [Troubleshooting](troubleshooting.md) | The editor does not load, changes do not show, uploads fail |

## Using it

| | |
|---|---|
| [Editing a shop](editing.md) | Sections, blocks, theme settings, drafts and publishing |
| [Content pages](content-pages.md) | Pages of your own, such as "About us" |
| [AI assistants](ai-assistants.md) | Asking Claude, ChatGPT or another one to change the draft |

## Adapting it

| | |
|---|---|
| [Configuration reference](configuration.md) | Every key under `odiseo_sylius_theme_editor` |
| [Extending](extending.md) | Your own pages, sections, blocks and dynamic sources |
| [How it works](how-it-works.md) | How a layout is stored, applied and previewed |
| [Contributing](../CONTRIBUTING.md) | Test application, test suites, coding standard |

## In one minute

Sylius 2 renders every page as a tree of **hooks**, configured in YAML. This plugin stores, per
channel, only what the merchant changed of that tree: the order of the sections, the hidden ones,
their settings and the ones they added. With nothing stored the shop renders exactly as configured
in code, and so it does again if you uninstall the plugin.

A **section** is a piece of a page: one Sylius or another plugin ships, or one the merchant added.
A **block** is a piece of an added section: a heading, a button, a group of other blocks.
**Theme settings** are colors, typography and measures of the whole shop.

Changes are saved as a **draft** while editing and reach the visitors when they are **published**.
