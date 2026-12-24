# Sylius Theme Editor

<p>
    <a href="https://github.com/odiseoteam/sylius-theme-editor-plugin/actions/workflows/build.yaml"><img src="https://img.shields.io/github/actions/workflow/status/odiseoteam/sylius-theme-editor-plugin/build.yaml?branch=master&style=flat-square" alt="Build status" /></a>
    <img src="https://img.shields.io/badge/sylius-2.2%20%7C%202.3-1abb9c?style=flat-square" alt="Sylius versions" />
    <img src="https://img.shields.io/badge/php-%5E8.2-777bb4?style=flat-square" alt="PHP version" />
</p>

## Introduction

This plugin lets a merchant change how a Sylius 2 shop looks from the admin: its logo, colors and fonts, and what each page shows and in which order. It edits the pages Sylius already renders, so there is no new theme to adopt and no template to rewrite.

![The theme editor](doc/images/editor-home.jpg)

### What makes this plugin different?

- ✅ **The whole shop, not only new pages** - Home, product, category, cart, login, registration, contact, the header and the footer. Move or hide the price, the buy button or the related products
- ✅ **Global styles** - Logo, color schemes that sections pick from, self-hosted fonts and one-click styles, applied to the shop theme you already have
- ✅ **Works with your plugins** - What other plugins add to those pages through Twig Hooks shows up in the editor on its own
- ✅ **Draft and publish** - Visitors see nothing until you publish, and the preview is the real shop
- ✅ **Version history** - The last 50 published versions are kept, and any of them comes back as a draft
- ✅ **Sections and blocks** - Hero, columns, FAQ, rich text and more, built with blocks that nest
- ✅ **Every language of the shop** - Texts, images and links per language, over one design
- ✅ **Pages ready to be found** - Titles, descriptions, `hreflang` and structured data in your content pages, filled in even when nobody writes them
- ✅ **Ready for AI assistants** - Ask the one you already use to change or translate a page. It works on the draft, and its changes are undone with one click
- ✅ **A design per channel** - Each with its own draft and its own styles
- ✅ **Two people at once** - If somebody else changed the same part, the editor asks instead of overwriting it
- ✅ **Nothing to undo** - Only the differences with your code are stored. Uninstall it and the shop renders as before
- ✅ **Yours to extend** - A new section is a Twig template and a few lines of YAML

> [!NOTE]
> This is a 0.x version: the configuration and the classes can still change between minor versions. They are listed in the [changelog](CHANGELOG.md).

<details open>
<summary>
 Screenshots
</summary> <br />

<table>
    <tr>
        <td width="50%" align="center">
            <a href="doc/editing.md#theme-settings"><img src="doc/images/editor-theme.jpg" alt="Theme settings" /></a>
            <br /><sub><b>Theme settings:</b> Styles, color schemes, logo and fonts</sub>
        </td>
        <td width="50%" align="center">
            <a href="doc/editing.md#sections"><img src="doc/images/editor-product.jpg" alt="Editing the product page" /></a>
            <br /><sub><b>Product page:</b> Its own sections, and yours among them</sub>
        </td>
    </tr>
    <tr>
        <td width="50%" align="center">
            <a href="doc/editing.md#seeing-it-on-a-phone"><img src="doc/images/editor-mobile.jpg" alt="Mobile preview" /></a>
            <br /><sub><b>Mobile:</b> The same page, as a phone shows it</sub>
        </td>
        <td width="50%" align="center">
            <a href="doc/installation.md#demo-content"><img src="doc/images/shop-home.jpg" alt="The demo shop" height="280" /></a>
            <br /><sub><b>The result:</b> The default Sylius theme, edited</sub>
        </td>
    </tr>
</table>

</details>

## Getting Started

1. ✅ Require the plugin
2. ✅ Import the configuration and the routes
3. ✅ Update the database
4. ✅ Wire the assets

**[👉 Follow the installation guide](doc/installation.md)**

Then open **Store design › Theme editor** in the admin.

### Quick Example

A section of your own:

```yaml
odiseo_sylius_theme_editor:
    section_types:
        testimonial:
            label: 'Testimonial'
            template: 'theme_editor/section/testimonial.html.twig'
            fields:
                author: { label: 'Author', type: text, default: 'Jane Doe' }
```

**[Learn more about extending it →](doc/extending.md)**

## Documentation

- 📦 **[Installation](doc/installation.md)** - Composer, configuration, assets, and demo content
- 🎨 **[Editing a shop](doc/editing.md)** - Sections, blocks, theme settings, drafts and publishing
- 📄 **[Content pages](doc/content-pages.md)** - Pages of your own, such as "About us"
- 🤖 **[AI assistants](doc/ai-assistants.md)** - Asking Claude, ChatGPT or another one to change the draft
- ⚙️ **[Configuration reference](doc/configuration.md)** - Every key under `odiseo_sylius_theme_editor`
- 🧩 **[Extending](doc/extending.md)** - Your own pages, sections, blocks and dynamic sources
- 🔍 **[How it works](doc/how-it-works.md)** - How a layout is stored, applied and previewed
- 🚑 **[Troubleshooting](doc/troubleshooting.md)** - The editor does not load, changes do not show, uploads fail
- 🤝 **[Contributing](CONTRIBUTING.md)** - Running the test application and the suites

## Compatibility

| Plugin | Sylius    | PHP             | Symfony   | Database                     |
| ------ | --------- | --------------- | --------- | ---------------------------- |
| `0.x`  | 2.2 · 2.3 | 8.2 · 8.3 · 8.4 | 6.4 · 7.4 | MySQL · MariaDB · PostgreSQL |

Sylius 2.0 and 2.1 can install it, but are not tested. The tools for AI assistants need Symfony 7.4.

## Professional Support

This plugin is maintained by [Odiseo](https://odiseo.io/en?utm_source=github&utm_medium=readme&utm_campaign=sylius-theme-editor-plugin). Need help with it, or with any Sylius project?

- 🛠️ **[Sylius development](https://odiseo.io/en/contact-us?utm_source=github&utm_medium=readme&utm_campaign=sylius-theme-editor-plugin)** - Help with this plugin or any Sylius project
- 🔌 **[More Sylius plugins](https://odiseo.io/en/products/sylius-plugins?utm_source=github&utm_medium=readme&utm_campaign=sylius-theme-editor-plugin)** - Browse all our Sylius plugins
