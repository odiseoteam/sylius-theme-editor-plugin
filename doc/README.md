# Documentation

Change how a Sylius shop looks, and what each of its pages shows, from the admin.
Back to the [project README](../README.md).

## I take care of the shop

| | |
|---|---|
| [First steps](first-steps.md) | A new look and a banner on the home page, in five minutes |
| [Editing a shop](editing.md) | Pages, sections, blocks, languages, publishing and version history |
| [Theme settings](theme-settings.md) | Styles, color schemes, logo and fonts |
| [Content pages](content-pages.md) | Pages of your own, such as "About us" |
| [AI assistants](ai-assistants.md) | Asking Claude, ChatGPT or another one to change the draft |

## I develop the shop

| | |
|---|---|
| [Installation](installation.md) | Four steps, updating, demo content and uninstalling |
| [Extending](extending.md) | Your own sections, blocks, pages, styles and dynamic sources |
| [Configuration reference](configuration.md) | Every key under `odiseo_sylius_theme_editor` |
| [How it works](how-it-works.md) | How a design is stored, applied and previewed |
| [Troubleshooting](troubleshooting.md) | The editor does not load, changes do not show, uploads fail |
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
