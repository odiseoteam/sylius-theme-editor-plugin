<p align="center">
    <a href="https://odiseo.io/en/products/sylius-plugins?utm_source=github&utm_medium=readme&utm_campaign=sylius-theme-editor-plugin" target="_blank">
        <img src="docs/public/theme-editor-og.png" alt="Odiseo Sylius Theme Editor Plugin" width="1280" />
    </a>
</p>
<p align="center">
    <a href="https://packagist.org/packages/odiseoteam/sylius-theme-editor-plugin"><img src="https://img.shields.io/packagist/v/odiseoteam/sylius-theme-editor-plugin.svg?style=flat-square" alt="Version" /></a>
    <a href="https://packagist.org/packages/odiseoteam/sylius-theme-editor-plugin"><img src="https://img.shields.io/packagist/dt/odiseoteam/sylius-theme-editor-plugin.svg?style=flat-square" alt="Downloads" /></a>
    <a href="https://github.com/odiseoteam/sylius-theme-editor-plugin/actions/workflows/build.yaml"><img src="https://img.shields.io/github/actions/workflow/status/odiseoteam/sylius-theme-editor-plugin/build.yaml?branch=master&style=flat-square" alt="Build status" /></a>
    <img src="https://img.shields.io/badge/sylius-2.2%20%7C%202.3-1abb9c?style=flat-square" alt="Sylius versions" />
    <img src="https://img.shields.io/packagist/dependency-v/odiseoteam/sylius-theme-editor-plugin/php?style=flat-square" alt="PHP version" />
    <a href="LICENSE"><img src="https://img.shields.io/packagist/l/odiseoteam/sylius-theme-editor-plugin.svg?style=flat-square" alt="License" /></a>
</p>

## Introduction

Change how a Sylius shop looks, and what each of its pages shows, from the admin: the logo, the colors, the fonts, and the sections of every page. You see the real shop while you do it, and your visitors see it when you publish.

It works on Sylius's default shop theme, or on any other built on Twig Hooks. There is no new theme to adopt.

<p align="center">
    <a href="https://demo.theme-editor.odiseo.io" target="_blank">
        <img src="docs/public/images/editor.gif" alt="Changing the title of a banner, choosing a style for the whole shop and publishing it" width="820" />
    </a>
</p>
<p align="center">
    <b><a href="https://demo.theme-editor.odiseo.io">Try the live demo →</a></b>
    &nbsp;·&nbsp;
    <a href="https://docs.theme-editor.odiseo.io">Documentation</a>
</p>

### What makes this plugin different?

- ✅ **The pages you already have, not only new ones** - Home, product, category, cart, login, registration, contact, the header and the footer. Move or hide the price, the buy button or the related products
- ✅ **Works with your plugins** - What they add to those pages through Twig Hooks shows up in the editor on its own
- ✅ **One look for everything** - Logo, color schemes, ten fonts served by your shop and one-click styles
- ✅ **Draft, publish, go back** - Nobody sees a change to the design until you publish it, and you can restore any of the last 50 versions
- ✅ **Every language and every channel** - Texts, images and links per language, and a design of its own for each channel
- ✅ **Ready for AI assistants** - Ask Claude or ChatGPT to change or translate a page. They work on the draft, and a person publishes
- ✅ **Yours to extend** - A new section is a Twig template and a few lines of YAML
- ✅ **Nothing to undo** - Only the differences with your code are stored. Uninstall it and the shop renders as before

<details open>
<summary>
 Screenshots
</summary> <br />

<table>
    <tr>
        <td width="50%" align="center">
            <img src="docs/public/images/editor-theme.jpg" alt="Styles and color schemes" />
            <br /><sub><b>Theme settings:</b> Styles, color schemes, logo and fonts</sub>
        </td>
        <td width="50%" align="center">
            <img src="docs/public/images/editor-product.jpg" alt="Editing the product page" />
            <br /><sub><b>Product page:</b> Its own sections, and yours among them</sub>
        </td>
    </tr>
    <tr>
        <td width="50%" align="center">
            <img src="docs/public/images/editor-languages.jpg" alt="Choosing the language to write in" />
            <br /><sub><b>Languages:</b> The same design, with the texts of each one</sub>
        </td>
        <td width="50%" align="center">
            <img src="docs/public/images/editor-versions.jpg" alt="Version history" />
            <br /><sub><b>Version history:</b> Who published, when and what changed</sub>
        </td>
    </tr>
</table>

</details>

> [!NOTE]
> This is a 0.x version: the configuration and the classes can still change between minor versions. The [changelog](CHANGELOG.md) says what changed.

## Getting Started

### Install it in 4 steps ⚡

1. ✅ Require the plugin
2. ✅ Update the database
3. ✅ Add the assets
4. ✅ Open the editor

**[👉 Follow the installation guide](https://docs.theme-editor.odiseo.io/installation)**

Already installed? **[Make your first change in five minutes →](https://docs.theme-editor.odiseo.io/first-steps)**

### Quick Example

A section of your own is a template and a few lines of configuration, and the merchant finds it in **Add section**:

```yaml
odiseo_sylius_theme_editor:
    section_types:
        testimonial:
            label: 'Testimonial'
            template: 'theme_editor/section/testimonial.html.twig'
            fields:
                author: { label: 'Author', type: text, default: 'Jane Doe' }
```

**[See it complete, template included →](https://docs.theme-editor.odiseo.io/extending#a-section)**

## Documentation

For merchants:

- 👋 **[First steps](https://docs.theme-editor.odiseo.io/first-steps)** - A new look and a banner on the home page, in five minutes
- 🎨 **[Editing a shop](https://docs.theme-editor.odiseo.io/editing)** - Sections, blocks, languages, drafts and version history
- 🖌️ **[Theme settings](https://docs.theme-editor.odiseo.io/theme-settings)** - Styles, color schemes, logo and fonts
- 📄 **[Content pages](https://docs.theme-editor.odiseo.io/content-pages)** - Pages of your own, such as "About us"
- 🤖 **[AI assistants](https://docs.theme-editor.odiseo.io/ai-assistants)** - Asking Claude, ChatGPT or another one to change the draft

For developers:

- 📦 **[Installation](https://docs.theme-editor.odiseo.io/installation)** - Four steps, updating, demo content and uninstalling
- 🧩 **[Extending](https://docs.theme-editor.odiseo.io/extending)** - Your own sections, blocks, pages, styles and dynamic sources
- ⚙️ **[Configuration reference](https://docs.theme-editor.odiseo.io/configuration)** - Every key under `odiseo_sylius_theme_editor`
- 🔍 **[How it works](https://docs.theme-editor.odiseo.io/how-it-works)** - How a design is stored, applied and previewed
- 🚑 **[Troubleshooting](https://docs.theme-editor.odiseo.io/troubleshooting)** - The editor does not load, changes do not show, uploads fail
- 🤝 **[Contributing](CONTRIBUTING.md)** - Running the test application and the suites

## Compatibility

| Plugin | Sylius    | PHP             | Symfony   | Database                     |
| ------ | --------- | --------------- | --------- | ---------------------------- |
| `0.x`  | 2.2 · 2.3 | 8.2 · 8.3 · 8.4 | 6.4 · 7.4 | MySQL · MariaDB · PostgreSQL |

PHP 8.2 is for Sylius 2.2: Sylius 2.3 needs 8.3. The tests run on MySQL and PostgreSQL. Sylius 2.0 and 2.1 can install it, but are not tested.

The tools for AI assistants need Symfony 7.4 and the MCP server of the Sylius admin.

## Professional Support

This plugin is maintained by [Odiseo](https://odiseo.io/en?utm_source=github&utm_medium=readme&utm_campaign=sylius-theme-editor-plugin). Need help with it, or with any Sylius project?

- 🛠️ **[Sylius development](https://odiseo.io/en/contact-us?utm_source=github&utm_medium=readme&utm_campaign=sylius-theme-editor-plugin)** - Help with this plugin or any Sylius project
- 🔌 **[More Sylius plugins](https://odiseo.io/en/products/sylius-plugins?utm_source=github&utm_medium=readme&utm_campaign=sylius-theme-editor-plugin)** - Browse all our Sylius plugins

## License

[MIT](LICENSE). The fonts in [`Resources/public/fonts`](Resources/public/fonts) are under the SIL Open Font License, with its text next to each one.
