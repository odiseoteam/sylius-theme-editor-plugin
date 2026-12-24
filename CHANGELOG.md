# Changelog

All notable changes to this project are documented here. The format is based on
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to
[Semantic Versioning](https://semver.org/spec/v2.0.0.html). While it is in 0.x, a minor version can
break compatibility.

## [0.1.0] - Unreleased

### Added

- Theme editor in the admin, with the real shop as a live preview: move, hide and configure the
  sections of the home, product, category, cart, login, registration, contact and content pages, and
  of the header and the footer.
- Sections to add: hero, image with text, rich text, columns, FAQ, product list, custom section and
  spacer, built with blocks that nest.
- Theme settings: one-click styles, color schemes, logo, browser icon, fonts for text and headings,
  button radius and page width.
- Color schemes that sections pick from, Sylius's header, navigation, footer and product lists
  included.
- Ten open-license fonts served by the shop itself.
- Texts, images and links per language in sections and blocks, written over a preview of the shop in
  that language.
- Content pages, with a title, a slug and a body per language.
- Title and description of the content pages for search engines, per language, with canonical and
  `hreflang` addresses, Open Graph and structured data. A page can be hidden from them.
- Draft, publish and discard, undo and redo, copy and paste, keyboard shortcuts.
- History of the published versions: who, when and what changed, and any of them back as a draft.
- Tools for AI assistants in the MCP server of the admin, when `sylius/admin-mcp-server-plugin` is
  installed: they read the theme and change its draft, never what is published. The editor loads those
  changes on its own and undoes them with one click.
- One design per channel.
- Detection of concurrent edits: when somebody else changed the same part, the editor asks which
  version stays.
- Image library with uploads, SVG among them, and links to products, categories and pages that
  follow them when their address changes.
- Dynamic sources: a text can show data of the product, category or page.
- Migrations for MySQL, MariaDB and PostgreSQL.
- Demo content in the `default` fixtures suite.
- English and Spanish translations.
