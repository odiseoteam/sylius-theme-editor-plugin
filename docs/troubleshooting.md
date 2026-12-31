---
description: 'What goes wrong most often, by what you see: the editor does not load, changes do not show, uploads fail.'
---

# Troubleshooting

For developers: what goes wrong most often, by what you see.

## "The editor did not load. Check that the admin assets of the plugin are built."

The admin controller is not in the build. Check the package in `package.json` and its entry in
`assets/admin/controllers.json`, then run `yarn install --force` and `yarn build`. See
[Installation](installation.md#3-add-the-assets).

After an update, `yarn install` without `--force` keeps the previous version.

## "The preview loaded but could not connect to the editor"

Either the shop controller is not in the build, see
`assets/shop/controllers.json`, or the theme of the shop does not call the
`sylius_shop.base#javascripts` hook.

## The preview is blank

The shop refuses to be shown in an iframe. Look for an `X-Frame-Options: DENY` header or a
`frame-ancestors` policy, and allow the shop's own origin: `X-Frame-Options: SAMEORIGIN`.

The preview is always loaded from the domain of the admin, whatever the domain of the channel. If your
server answers only the admin there, let it answer the shop too.

## "There is nothing to preview on this page yet"

The product page needs a product in the channel, the category page a category in its menu, and the
content page an enabled page, each translated to the language on screen.

## A published change does not show in the shop

An HTTP cache or a CDN in front of the shop still has the previous page. The plugin clears its own
cache, not theirs.

That cache is `cache.app`. With more than one server it has to be shared, in Redis for example: with
files, publishing clears only the one of the server that answered, and the others take up to five
minutes.

## A page or a section is missing in the editor

Only the pages under `pages` can be edited, and only what is rendered by hooks. A template overridden
without its hooks shows fewer sections. See [Extending](extending.md#a-page).

## A text shows in another language

That language has no text of its own, so it shows the one of the default language of the channel.
Choose the language at the top of the editor and write it.

A title of Sylius that nobody changed comes from its translations, and not every language has all of
them.

## A link goes nowhere

A link to a product, a category or a page that is not translated to the language of the visitor is
`#`: the shop has no address for it in that language. Translate it, or give the link another value in
that language.

## A font does not change

The files are missing from `public/bundles/odiseosyliusthemeeditorplugin/fonts`: run
`bin/console assets:install`. Until then the shop shows the font that follows in the family, so the
text is still there.

## The logo does not change

The shop uses a Sylius theme with its own `shared/logo.html.twig`. A theme wins over the editor: in
that template, show the logo `odiseo_theme_editor_logo()` gives when it gives one, and the theme's own
markup otherwise.

## "This file is not an accepted image"

For an SVG: it has a script, an event attribute such as `onload`, a link, an embedded image or
something it loads from elsewhere. Export it again as a plain SVG.

## "The web server rejected the image"

PHP accepts the size but the web server does not. In nginx the limit is 1 MB until you raise it:

```nginx
client_max_body_size 6m;
```

If the limit the editor shows is below 5 MB, it comes from `upload_max_filesize` or `post_max_size`
of PHP.

## Some icons are missing

Symfony UX Icons downloads the icons it does not have from Iconify, the first time each one is used.
In a server without access to the internet, [import
them](https://symfony.com/bundles/ux-icons/current/index.html) before deploying.
