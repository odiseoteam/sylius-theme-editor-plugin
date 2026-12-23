[← Content pages](content-pages.md) · [Docs index](README.md) · [Configuration reference →](configuration.md)

# AI assistants

Ask the assistant you already use, such as Claude or ChatGPT, to change the design of the shop. It
works on the draft: you review the result in the editor, and you publish it.

![A change of an assistant, in the editor](images/editor-assistant.jpg)

## What to ask

- "Add a banner at the top of the home page for the winter sale, with a button to the T-shirts."
- "Which sections does the product page have? Hide the related products."
- "Translate the home page to Spanish."
- "Try the Botanic style, with square corners."
- "Put the questions we get most about shipping in a FAQ at the end of the home page."

## What it can do

| | |
|---|---|
| Sections and blocks | Add, change, move, hide and remove them, in every page of the editor |
| Texts, images and links | Write them, in any language of the shop. Images are the ones already in the library |
| Theme settings | Colors, fonts, logo, measures and one-click styles |

It uses what the editor offers: the sections, blocks and fields of your configuration, the ones you
and other plugins added included. Everything it writes goes through the same checks, and when
something is not valid nothing is saved and it is told why.

It cannot publish, discard the draft, restore a version, upload or delete images, write templates or
CSS, or change the text of the [content pages](content-pages.md), which have no draft.

## Reviewing and undoing

While an open editor has nothing unsaved, it loads what the assistant changes on its own. It says "An
AI assistant changed this draft", with a button to undo it.

**Undo its changes** brings back the draft you had before the assistant started, or leaves none if
there was none. What it does in a row is undone together. If you edited after it, the button asks
first, because those edits go too. The offer ends when the draft is published or discarded.

If the assistant and you change the same part at once, nobody is overwritten: it is told to read the
page again, and the editor [asks you which version stays](editing.md).

## Setting it up

The tools are added to the MCP server of the Sylius admin, a plugin of Sylius:

```bash
composer require sylius/admin-mcp-server-plugin
```

Follow [its instructions](https://github.com/Sylius/AdminMcpServerPlugin) to finish installing it and
to connect your assistant to `https://your-shop.com/mcp/admin`. There is nothing to configure here:
the tools of the theme show up among the ones of the server. To check it:

```bash
bin/console debug:mcp --server=sylius_admin | grep theme
```

- It needs **Symfony 7.4**. With 6.4 the editor works the same, without this.
- Use **0.2.2 or later**: the previous versions have two known vulnerabilities.
- It is a 0.x version, and so is the MCP bundle it uses: they can change, and these tools with them.
- Like the other official plugins, it sends usage data to Sylius. Read its telemetry policy.

> [!IMPORTANT]
> Whoever can connect an assistant can change the draft of the theme: administrators with
> `ROLE_API_ACCESS`. If you limit who enters the editor by its routes, this is another way in.

### What the provider of the assistant receives

What the assistant reads: the texts and settings of the draft, the names and codes of the products,
categories and pages it looks for, and the address of the preview. Whoever has that address sees the
draft for two hours.

### Turning it off

```yaml
odiseo_sylius_theme_editor:
    mcp:
        enabled: false
```

## The tools

| | |
|---|---|
| `get_theme` | Channels, languages, pages, theme settings and styles |
| `get_theme_options` | The sections and blocks there are, and their fields |
| `get_theme_page` | What a page has, and the texts to translate |
| `search_theme_content` | Products, categories, pages and images to link to |
| `update_theme_page` | Changes a page: `add`, `update`, `move`, `remove` |
| `update_theme_settings` | Changes the theme settings, or applies a style |

---

[← Content pages](content-pages.md) · [Docs index](README.md) · [Configuration reference →](configuration.md)
