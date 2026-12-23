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
| Rich text | Centered text |
| Columns | Three columns with icons, ready to be edited |
| FAQ | Questions that open and close |
| Product list | The latest products |
| Custom section | Empty: build it with blocks |
| Spacer | Empty space |

These can also be renamed, duplicated, copied, pasted and removed.

## Blocks

Sections you add are made of blocks: heading, text, button, image, icon, video, divider, spacer,
accordion and **group**. A group holds other blocks in a column or in a row, with its own color
scheme and border, and groups can go inside groups.

In the product, category and content pages a text can show a piece of data instead of a fixed text:
the name of the product, the description of the category. Use the button next to the field to connect
it.

Links point to a product, a category or a page, and keep working when its address changes. Any other
address can be typed in.

## Languages

With more than one language in the channel, the menu next to the page chooses the one you write in.
The shop in the middle changes with it, and so does what the tree says of each section.

![Writing in another language](images/editor-languages.jpg)

- **What changes per language:** texts, images and links.
- **What does not:** colors, sizes, alignment, the order of the sections and what is hidden. Adding,
  moving or removing a section does it in every language.

In a language other than the default one of the channel, the column on the right shows only what can
be translated. An empty field shows, faded, what the visitors of that language see meanwhile: the text
of the default language. Write in it to give the language its own; empty it to go back.

A text connected to a piece of data is not there: a product already has its name in each language.

If the page has nothing in that language, a content page nobody translated for example, the editor
says so and stays where it was. A product or a category without that language is replaced by another
one that has it.

## Images

Images are uploaded from the field itself and stay in a library to be used again. JPG, PNG, WebP, GIF,
AVIF and SVG, up to 5 MB, or less if the server does not allow that much.

An SVG that could run code or load something from elsewhere is refused. What drawing programs export
is accepted.

## Theme settings

The palette button at the top opens the settings of the whole shop.

![Theme settings](images/editor-theme.jpg)

- **Styles:** a whole look in one click: colors, fonts and the shape of the buttons. It changes
  neither the logo nor the scheme each section picked. One undo takes it back, and nothing is
  published until you save. **Original look** goes back to the shop's own.
- **Color schemes:** four sets of colors, each with a background, a text color and a color for
  buttons and links. **Shop** is the page itself; **Soft**, **Dark** and **Brand** are for the
  sections that pick them. Change a scheme and every section that uses it follows.
- **Logo and icon:** the logo of the header, the footer, the checkout and the error pages, its width,
  and the icon of the browser tab. Without a logo the shop shows its own.
- **Typography:** a font for the text and another one for the headings, among ten that the shop
  serves itself, and their size and weight.
- **Buttons** and **Page:** the corners of the buttons and the width of the content.

A setting left empty uses what the theme brings.

### Color schemes in sections

Sections and groups have a **Color scheme** field. The ones Sylius ships have it too: the
announcement bar, the header, the navigation, the footer and the product lists of the home. Text,
headings, links and buttons take the colors of the scheme; buttons get black or white text,
whichever reads better. In **Shop** they are the ones of the page.

## Seeing it on a phone

![Mobile preview](images/editor-mobile.jpg)

## Saving and publishing

Every change is saved on its own as a draft. Visitors do not see it.

**Save** publishes the draft of the channel: all its pages and the theme settings, not only the page
on screen. **⋯ › Discard changes** throws the draft away and goes back to what is published.

If somebody else changed or discarded the same part while you were editing, the editor asks which of
the two versions stays. Changes in different parts of the shop do not get in each other's way.

## Version history

Every time you publish, that version of the whole design is kept: all the pages, the header, the
footer, the theme settings and every language. **⋯ › Version history** lists them, with the date, who
published each one and what changed.

![Version history](images/editor-versions.jpg)

**Restore** brings one back as a draft. The shop stays as it is: look at it in the preview and press
**Save** to publish it, or discard it. If there are unpublished changes, yours or somebody else's, it
asks before replacing them.

**Before the first version** is what the shop showed before the first publish. It is always there,
along with the last 50 versions of each channel.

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

- A text cannot be left blank in one language only: empty, it shows the one of the default language.
- The logo and the theme settings are the same in every language.
- The texts of the default language are also the ones a language without its own shows. If the default
  language of the channel changes, write the texts of the previous one in its place first: until then,
  a text that was never translated is shared by both, and changing it changes it for both.
- In a shop that keeps the language in the session and not in the address
  (`sylius_shop.locale_switcher: storage`), the preview is always in the same language.
- A version is restored whole: not one page of it, nor one language.
- The history keeps the design, not what it points to. A product, a category or a content page shows as
  it is today, and an image deleted from the server does not come back.
- All the products share one design, and so do the categories and the content pages.
- The editor itself needs a computer screen. The shop it edits does not.
- There is one logo: a scheme with a dark background shows the same one.

---

[← Installation](installation.md) · [Docs index](README.md) · [Content pages →](content-pages.md)
