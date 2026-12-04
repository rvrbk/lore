# Decks in Lore

## Intent

Present verbeek.ug (projects, services, history, values, vision) with real slides, from inside Lore. Several versions for different audiences are drawn from one set of base content, so a fact is changed in one place.

## Goals, non-goals, anti-goals

**Goals**
- Write a deck as a Lore page and show it as full-screen, visual slides.
- Pull shared pages (Vision, History, Values, Services) into any deck.
- Save a deck as a landscape PDF.

**Non-goals (first version)**
- A click-to-edit slide builder.
- Public share links, PowerPoint export, speaker notes, animations.
- Freezing a sent deck. The saved PDF is the record of what was sent.

**Anti-goals**
- Slides that look like a printed document.
- The same fact typed into more than one deck.

## Approaches

| Approach | Trade-off | |
| --- | --- | --- |
| A. Decks written as pages | Least to build; reuses the editor, revisions and MCP tools. Text with a few keywords, fixed set of layouts. | **Chosen** |
| B. Deck builder with forms | Nothing to memorise. New tables and screens, and a form per kind of slide. | Later, if the text format annoys |

## How a deck is written

A page is a deck when its first line is `deck: <style>`. The style is one of the existing PDF export styles (`verbeek-ug`, `prompt-a-tool`, `job-scout`, `crowded-airport`, `lore`). An unknown style falls back to `verbeek-ug`.

A line holding only `---` starts a new slide (not inside code blocks). A slide may start with settings lines, followed by its Markdown:

```
deck: verbeek-ug
---
layout: cover

# Smart custom software
An introduction
---
include: Vision
layout: statement
---
layout: columns

# Where we fit together

### We bring
- …

### You bring
- …
```

**Layouts**

| Layout | Shows |
| --- | --- |
| `text` (default) | heading and body |
| `cover` | logo, large title, subtitle, web address |
| `statement` | one large sentence on the accent colour |
| `cards` | each `###` section as a card, side by side |
| `steps` | like `cards`, numbered in order |
| `columns` | two `###` sections side by side |
| `gallery` | `###` sections that each hold an image and a short text |

**Includes.** `include: <page title>` uses that page's body as the slide's content, with its title as the heading unless the content has its own. It matches like `[[Title]]` links: case-insensitive, same space first. Anything the slide itself writes follows the included content. An included page cannot include another. A missing page shows a visible "Missing page: …" notice on the slide.

## Screens

- **Deck page:** looks like any page, with a **Present** button in place of Export PDF, and a **New deck** page template to start from.
- **Present** (`pages/{page}/deck`, logged-in users only): 16:9 slides scaled to the window. Arrow keys, space and click move; Esc returns to the page.
- **Save as PDF:** a button that opens the browser's print dialog, with print styles giving one landscape slide per sheet, colours included.

## Look

Colours, fonts, logo and web address come from `PdfStyle`, so decks and page exports stay alike.

## Constraints

- Raw HTML in pages stays stripped.
- No new PHP or JavaScript packages, and nothing new to install on the server.
- Images are normal Lore uploads. Uploads over about 1 MB still fail on production until the nginx limit is raised.
- The repository is public: no client or partner names in code, tests or templates.

## Left to the builder (my calls)

- No database change: a deck is recognised from its first line.
- Content that does not fit a slide is not shrunk; the slide is outlined on screen (never in print) so it can be split.
- Slide parsing lives in its own class, tested apart from the screens.
- Brand fonts are served to the browser through the existing Vite build.
- Existing MCP page tools are enough to draft decks; no new tool.

## After building

Create the base pages (Vision, History, Values, Services, Products) and the first decks in the business space from the content already agreed. These are wiki writes, so they are confirmed before they are made.
