[← Theme settings](theme-settings.md) · [Docs index](README.md) · [AI assistants →](ai-assistants.md)

# Content pages

For whoever takes care of the shop: pages of your own, such as "About us" or "Shipping and returns". They
are in **Store design › Pages**.

Each one has a code, can be enabled or disabled, and has a title, a slug and a body in every language
of the shop. An enabled page is published at `/{locale}/pages/{slug}`, for example
`/en_US/pages/about-us`. A disabled one answers 404.

What surrounds the text is designed in the theme editor, choosing **Content page** in the menu at the
top. All of them share that design: a section added there shows in every page.

To link to a page from a button or a text, search for it in the link field. The link goes to the page
in the language of whoever visits.

The body accepts bold, italics, underline, links, lists and headings. Any other tag is removed.

## Search engines and sharing

![A content page](images/page-form.jpg)

In every language a page can have a **title** and a **description** of its own for search engines and
for whoever shares its link. Both can be left empty:

| | Written | Empty |
|---|---|---|
| Title | As written, without the name of the shop | The title of the page and the name of the shop |
| Description | As written | The beginning of the body |

**Hide from search engines** asks them not to list the page. It stays online for whoever has the link.

The rest is automatic: the canonical address, the address of the page in each language of the channel
(`hreflang`), what social networks and messaging apps show of a link (Open Graph), and structured data
that tells search and answer engines what the page is, in which language, when it changed and which
shop publishes it (JSON-LD, a `WebPage` of schema.org). A hidden page leaves out its addresses and the
structured data.

There is no `hreflang` in a shop that keeps the language in the session
(`sylius_shop.locale_switcher: storage`): the address does not say which one.

To leave all of this to another plugin, disable it:

```yaml
sylius_twig_hooks:
    hooks:
        'sylius_shop.theme_editor_page.show#metatags':
            metadata:
                enabled: false
```

The pages hidden from search engines stay hidden, because that tag is another hookable, `robots`, and a
title written for search engines is still the one of the browser tab.

What it does not do yet: an image for the shared link, a sitemap, and a redirect when the slug of a
page changes.

---

[← Theme settings](theme-settings.md) · [Docs index](README.md) · [AI assistants →](ai-assistants.md)
