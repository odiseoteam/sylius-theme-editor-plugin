---
description: 'Connect Claude, ChatGPT or another agent over MCP so it changes the draft of the theme, and what it can do.'
---

# AI assistants

Ask the assistant you already use, such as Claude or ChatGPT, to change the design of the shop. It
works on the draft: you review the result in the editor, and you publish it.

![A change of an assistant, in the editor](/images/editor-assistant.jpg)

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
page again, and the editor [asks you which version stays](editing.md#saving-and-publishing).

## Try it on the demo

The [live demo](https://demo.theme-editor.odiseo.io) accepts assistants, so you can try this without
installing anything in a shop. With Claude Code:

```bash
claude mcp add --transport http sylius-theme-demo https://demo.theme-editor.odiseo.io/mcp/admin
claude mcp login sylius-theme-demo
```

Sign in with `sylius` / `sylius`, allow the access and ask it for one of the changes above. Then look at the
draft in [its editor](https://demo.theme-editor.odiseo.io/admin/theme-editor), and publish it with **Save**.

The demo only has the tools of the theme, and it goes back to how it was every night: the next day, your
assistant signs in again.

## Setting it up

The tools are added to the MCP server of the Sylius admin, a plugin of Sylius. A developer installs it
once; there is nothing to configure in the theme editor.

### 1. Install the server

```bash
composer require sylius/admin-mcp-server-plugin
```

Read the notes of [its instructions](https://github.com/Sylius/AdminMcpServerPlugin#installation) first: some
versions need a patch or one more file. Symfony Flex registers it. Without Flex, follow its [manual
installation](https://github.com/Sylius/AdminMcpServerPlugin/blob/main/docs/manual-installation.md).

### 2. Create its keys

They sign the access of the assistants. Until they are configured, the shop does not load.

```bash
mkdir -p config/jwt
openssl genrsa -out config/jwt/mcp_private.pem 4096
openssl rsa -in config/jwt/mcp_private.pem -pubout -out config/jwt/mcp_public.pem
openssl rand -hex 32
```

```dotenv
# .env.local
SYLIUS_ADMIN_MCP_SERVER_API_URL=https://your-shop.com/api/v2/admin/
SYLIUS_ADMIN_MCP_SERVER_OAUTH_PRIVATE_KEY=%kernel.project_dir%/config/jwt/mcp_private.pem
SYLIUS_ADMIN_MCP_SERVER_OAUTH_PUBLIC_KEY=%kernel.project_dir%/config/jwt/mcp_public.pem
SYLIUS_ADMIN_MCP_SERVER_OAUTH_PASSPHRASE=
SYLIUS_ADMIN_MCP_SERVER_OAUTH_ENCRYPTION_KEY=the-result-of-the-last-command
```

PHP has to be able to read both files. Keep them, and the encryption key, out of the repository. The
API URL is for the other tools of the server: the ones of the theme do not use it.

### 3. Allow the domain of the shop

The server only answers to `localhost` until you list the domain. Without this, the assistant signs in
and then fails to connect.

```yaml
# config/packages/sylius_admin_mcp_server.yaml
mcp:
    servers:
        sylius_admin:
            http:
                allowed_hosts: ['your-shop.com', 'localhost', '127.0.0.1']
```

### 4. Update the database

```bash
bin/console doctrine:migrations:migrate
bin/console cache:clear
```

To check that the tools are there:

```bash
bin/console debug:mcp --server=sylius_admin | grep theme
```

### 5. Choose who can connect

In the admin, edit the administrator and check **API access** (`ROLE_API_ACCESS`). Whoever connects an
assistant signs in as an administrator who has it.

### 6. Connect the assistant

The address is `https://your-shop.com/mcp/admin`. The first time, the admin opens in the browser to
sign in and allow the access. If you are signed in as an administrator without API access, sign out
first.

**Claude Code.** In the folder you are going to work in, or with `--scope user` in the first command
to have it in all of them:

```bash
claude mcp add --transport http my-shop https://your-shop.com/mcp/admin
claude mcp login my-shop
```

A shop in your computer works too, with its `http://localhost` address.

**The desktop app of Claude.** The Code tab uses the servers of Claude Code: connect it as above, and
start a new session in the same folder.

**Claude or ChatGPT in the browser.** Add the address as a custom connector. They connect from their
own servers, so the shop has to be public and have a valid certificate.

[The instructions of the server](https://github.com/Sylius/AdminMcpServerPlugin#connecting-mcp-clients)
have other assistants. Then ask it "Which sections does the home page have?", which changes nothing.

### Before you use it

- It needs **Symfony 7.4**. With 6.4 the editor works the same, without this.
- Use **0.2.2 or later**: the previous versions have two known vulnerabilities.
- It is a 0.x version, and so is the MCP bundle it uses: they can change, and these tools with them.
- Like the other official plugins, it sends usage data to Sylius. Read its telemetry policy.

> [!IMPORTANT]
> Whoever can connect an assistant can change the draft of the theme. If you limit who enters the
> editor by its routes, this is another way in.
>
> The server also has the tools of Sylius for products, orders, customers and the rest of the shop.
> Those have no draft: what they change is live. Read what the assistant asks you to approve, or
> [turn off the ones you do not
> need](https://github.com/Sylius/AdminMcpServerPlugin/blob/main/docs/configuration.md).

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
