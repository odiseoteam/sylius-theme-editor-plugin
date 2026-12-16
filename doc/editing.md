[← Installation](installation.md) · [Docs index](README.md) · [Content pages →](content-pages.md)

# Editing a shop

Open **Store design › Theme editor** in the admin.

![The editor](images/editor-home.jpg)

- **Left:** the sections of the page, from top to bottom.
- **Middle:** your shop, with the changes you have not published yet.
- **Right:** the settings of what is selected.

## Choosing what to edit

The menu at the top changes the page: home, product, category, cart, content page, login,
registration and contact. The **header** and the **footer** are in all of them and are shared: change
them once.

A product, category or content page is edited once for all of them. The row above the tree chooses
which one you see while editing.

With more than one channel, a selector at the top of the left column chooses the channel. Each one
has its own design, its own draft and its own theme settings.

## Sections

Click a section in the tree or on the shop to select it. From the tree, the toolbar over the shop or
the **⋯** menu you can:

- **Move it:** drag it in the tree, or use the arrows.
- **Hide it:** it stays in the tree and nobody sees it in the shop.
- **Change its settings:** on the right. Some of the sections Sylius ships have none: they can only
  be moved and hidden.
- **Open it:** some sections have others inside. In the product page you can move or hide the name,
  the price, the buy button and the description one by one.

**Add section** adds a new one to the header, the page or the footer:

| Section | What it is for |
|---|---|
| Hero | A large banner with an image or a color, and text and buttons over it |
| Image with text | An image on one side, text on the other |
| Rich text | Centered text, with an optional background |
| Columns | Three columns with icons, ready to be edited |
| FAQ | Questions that open and close |
| Product list | The latest products |
| Custom section | Empty: build it with blocks |
| Spacer | Empty space |

These can also be renamed, duplicated, copied, pasted and removed.

## Blocks

Sections you add are made of blocks: heading, text, button, image, icon, video, divider, spacer,
accordion and **group**. A group holds other blocks in a column or in a row, with its own background
and border, and groups can go inside groups.

In the product, category and content pages a text can show a piece of data instead of a fixed text:
the name of the product, the description of the category. Use the button next to the field to connect
it.

Links point to a product, a category or a page, and keep working when its address changes. Any other
address can be typed in.

## Images

Images are uploaded from the field itself and stay in a library to be used again. JPG, PNG, WebP, GIF
and AVIF, up to 5 MB, or less if the server does not allow that much.

## Theme settings

The palette button at the top opens the settings of the whole shop: colors, typography, the shape of
the buttons and the width of the page.

![Theme settings](images/editor-theme.jpg)

A setting left empty uses what the theme brings.

## Seeing it on a phone

![Mobile preview](images/editor-mobile.jpg)

## Saving and publishing

Every change is saved on its own as a draft. Visitors do not see it.

**Save** publishes the draft of the channel: all its pages and the theme settings, not only the page
on screen. **⋯ › Discard changes** throws the draft away and goes back to what is published.

If somebody else changed or discarded the same part while you were editing, the editor asks which of
the two versions stays. Changes in different parts of the shop do not get in each other's way.

## Keyboard shortcuts

On a Mac, <kbd>⌘</kbd> instead of <kbd>Ctrl</kbd>.

| | |
|---|---|
| <kbd>Ctrl</kbd> <kbd>Z</kbd> / <kbd>Ctrl</kbd> <kbd>Y</kbd> | Undo / redo |
| <kbd>Ctrl</kbd> <kbd>S</kbd> | Save and publish |
| <kbd>Ctrl</kbd> <kbd>D</kbd> | Duplicate |
| <kbd>Ctrl</kbd> <kbd>C</kbd> / <kbd>Ctrl</kbd> <kbd>V</kbd> | Copy / paste a section or a block |
| <kbd>Ctrl</kbd> <kbd>Shift</kbd> <kbd>H</kbd> | Hide or show |
| <kbd>Shift</kbd> <kbd>⌫</kbd> | Remove |
| <kbd>Shift</kbd> <kbd>↑</kbd> / <kbd>Shift</kbd> <kbd>↓</kbd> | Select the previous / next one |
| <kbd>Esc</kbd> | Close what is open, or clear the selection |

## What it does not do yet

- The text of sections and blocks is the same in every language of the shop.
- There is no history of published versions.
- All the products share one design, and so do the categories and the content pages.
- The editor itself needs a computer screen. The shop it edits does not.

---

[← Installation](installation.md) · [Docs index](README.md) · [Content pages →](content-pages.md)
