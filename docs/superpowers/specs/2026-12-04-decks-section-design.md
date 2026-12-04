# Decks as their own section

Replaces the page-based decks of `2026-12-04-decks-design.md`.

## Intent

Decks stored as wiki pages sit under spaces, which is confusing. They get their own section, with one shared ledger of facts that every deck draws on, and exports to PDF and PowerPoint.

## Goals, non-goals, anti-goals

**Goals**
- A **Decks** menu item holding the ledger and the decks.
- Build a deck with forms: no `deck:`, `include:` or `---` to type.
- Change a ledger entry once and every deck that uses it follows.
- Present, save as PDF, and download as editable PowerPoint.

**Non-goals (first version)**
- Drag and drop, a live preview beside the form, public share links.
- Revision history for ledger entries and slides (wiki pages had it; this does not).
- Export formats other than PDF and PowerPoint.
- Decks in the global search or the Markdown zip export.

**Anti-goals**
- Two ways of making a deck.
- Deck content showing up under spaces.

## Approaches

| Approach | Trade-off | |
| --- | --- | --- |
| A. New section with forms | Clearest to use; new tables and screens. | **Chosen** |
| B. New section, same text format | Quicker; keywords still typed. | |
| C. Menu over wiki pages | Smallest; pages still under spaces. | |

## Data

- **Ledger entry:** title (unique), body (Markdown), position.
- **Deck:** title, style (a `PdfStyle`), who created it.
- **Slide:** deck, position, layout, ledger entry (optional), own text (Markdown, optional).

A slide shows its ledger entry first (titled with the entry's title unless the body starts with its own heading), then its own text. Layouts stay `text`, `cover`, `statement`, `cards`, `steps`, `columns`, `gallery`. In the last four, each `###` heading in the text still starts a new card, step or column; the form says so.

A ledger entry that a slide uses cannot be deleted; the message names the decks.

## Screens

- **Decks:** list of decks (new, duplicate, delete) and a link to the ledger.
- **Ledger:** list, add, edit, reorder, delete. Editing uses the existing Markdown editor, so image upload works.
- **Deck:** title and style, then the slides in order. Per slide: layout, ledger entry, own text, move up, move down, remove. Add slide. Duplicating a deck is how a new version starts.
- **Actions:** Present, PDF (opens the presentation and its print dialog), PowerPoint.

Any logged-in user may use the section.

## Exports

- **PDF:** the browser's print dialog, as today.
- **PowerPoint:** a `.pptx` built with `phpoffice/phppresentation` (new dependency, LGPL-3.0; a dry run resolves cleanly with 8 packages). Editable text boxes, native tables and pictures, with the style's colours, logo and web address. Supported: headings, paragraphs, bold, italic, lists, links, images from Lore uploads, tables; code blocks as plain text. It resembles the web slides but is not identical. Brand fonts are named, not embedded, so a computer without them substitutes. Text that does not fit is not shrunk.

## Replacing the page decks

Remove the `deck:` page behaviour, its template, its route and the Present button on pages. The slide view, styling and the page PDF export stay.

After deploying, copy the existing `deck`-tagged pages into the ledger and one deck, check it, then delete those pages. Both the writes and the deletions are confirmed first.

## Constraints

- Nothing new to install on the server beyond Composer packages (`zip`, `xml` and `gd` are needed; GD is present).
- Raw HTML stays stripped.
- The repository is public: no client or partner names in code or tests.
- Deploying needs `migrate --force` and `composer install`.

## Left to the builder (my calls)

- MCP tools to list and read the ledger and decks, and to create or update them, so decks can still be drafted for you. No delete tool.
- The current `Deck` class is reshaped to read slides from the database; web and PowerPoint share its output.
