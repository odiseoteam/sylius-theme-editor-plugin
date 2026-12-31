---
description: 'What the theme editor changes in a Sylius shop, how to try it, and where to start.'
---

# Introduction

Sylius Theme Editor changes how a Sylius 2 shop looks, and what each of its pages shows, from the
admin: the logo, the colors, the fonts, and the sections of every page. You see the real shop while you
do it, and your visitors see it when you publish.

It works on Sylius's default shop theme, or on any other built on Twig Hooks. There is no new theme to
adopt.

![Changing the title of a banner, choosing a style for the whole shop and publishing it](/images/editor.gif)

## Try it

The [live demo](https://demo.theme-editor.odiseo.io) is a shop with the editor installed. Open [its
editor](https://demo.theme-editor.odiseo.io/admin/theme-editor), sign in with `sylius` / `sylius` and
change whatever you want: it goes back to how it was every night.

You can also [connect your coding agent to it](ai-assistants.md#try-it-on-the-demo), without installing
anything in a shop.

## Where to start

| If you | Read |
|---|---|
| Run a shop that already has it | [First steps](first-steps.md) |
| Develop a shop and want to add it | [Installation](installation.md) |
| Want an AI assistant to do the changes | [AI assistants](ai-assistants.md) |
| Want to offer sections of your own | [Extending](extending.md) |

## In one minute

Sylius 2 renders every page as a tree of **hooks**, configured in YAML. This plugin stores, per
channel, only what the merchant changed of that tree: the order of the sections, the hidden ones,
their settings and the ones they added. With nothing stored the shop renders exactly as configured
in code, and so it does again if you uninstall the plugin.

A **section** is a piece of a page: one Sylius or another plugin ships, or one the merchant added.
A **block** is a piece of an added section: a heading, a button, a group of other blocks.
**Theme settings** are colors, typography and measures of the whole shop.

Changes are saved as a **draft** while editing and reach the visitors when they are **published**.

## Compatibility

| Plugin | Sylius | PHP | Symfony | Database |
|---|---|---|---|---|
| `0.x` | 2.2, 2.3 | 8.2, 8.3, 8.4 | 6.4, 7.4 | MySQL, MariaDB, PostgreSQL |

PHP 8.2 is for Sylius 2.2: Sylius 2.3 needs 8.3. The tools for AI assistants need Symfony 7.4.

::: info A 0.x version
The configuration and the classes can still change between minor versions. The
[changelog](https://github.com/odiseoteam/sylius-theme-editor-plugin/blob/master/CHANGELOG.md) says what changed.
:::
