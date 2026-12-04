# Uploads

Replaces the Decks section (`2026-12-04-decks-section-design.md`).

## Intent

Instead of building decks with forms in Lore, the owner asks Claude to make the thing and saves the finished file in Lore. A new **Uploads** section keeps those files findable: searchable, categorised, tagged and reachable over MCP.

## Goals, non-goals, anti-goals

**Goals**
- Add, find, download, edit and delete files in an Uploads section.
- One category per upload, any number of tags.
- The same over MCP, including adding a file made in a Claude session.
- Files up to 100 MB.
- Decks and their ledger are removed, without losing their content.

**Non-goals**
- Searching inside files.
- Listing the images and attachments already placed in pages.
- Versions of a file, public share links, previews other than the browser's own for PDF and images.

**Anti-goals**
- Two places to make or keep a deck.
- Losing deck or ledger content in the switch.

## Approaches

| Approach | Trade-off | |
| --- | --- | --- |
| A. A separate library | Clean list; small to build. Finds by what you type about a file. | **Chosen** |
| B. A plus search inside files | Finds a sentence on a slide; text extraction, new packages, fails on image-only files. | |
| C. A plus existing page attachments | One place for every file; fills up with screenshots. | |

## Data

- **Upload:** title, description (optional), category (optional), owner, stored path, original filename, size, SHA-256.
- **Category:** a name, per owner. Created by typing a new name; removed when its last upload leaves it.
- **Tags:** the existing shared tags. Uploads join pages, tasks and reminders on the tag pages, tag suggestions and the clean-up of unused tags.

## Screens

- **Uploads** (in the menu where Decks was): newest first, with title, category, tags, size and date. Search box, category filter, tag filter.
- **Add:** choose a file; title defaults to the filename; description, category, tags.
- **Edit:** the same fields. Replacing the file is not possible: delete and add again.
- **Download:** PDF and images open in the browser, everything else downloads. **Delete** asks first and removes the file from disk.
- **Global search:** uploads appear as their own result type.

Search matches title, description, original filename, category and tag names.

## MCP

- List and search (text, category, tag), get one with a short-lived download link, add, update details, delete.
- Adding returns a single-use upload link valid for 10 minutes, as receipts do; title, category and tags are given when asking for the link. The upload record exists only once the file has arrived.

## Files and limits

- Allowed types are those of page uploads (png, jpg, jpeg, gif, webp, pdf, txt, md, csv, zip, docx, xlsx, pptx). No HTML, SVG or scripts.
- 100 MB for Uploads. Page images and receipts keep their 10 MB.
- `public/.user.ini`: `upload_max_filesize = 100M`, `post_max_size = 105M`.
- The owner changes nginx (needs sudo): `client_max_body_size 105M;` in the Lore site.
- Stored on the private disk, in a folder apart from page uploads.
- **Not backed up:** the nightly backup holds the database only. Out of scope here; the server had 18 GB free on 2026-12-04.

## Removing Decks

1. Before any removal is deployed, save each deck (PowerPoint and PDF) and the ledger (one Markdown file) from production into a local folder.
2. Deploy Uploads, add those files to it, and check they open.
3. Only then deploy the removal: screens, routes, MCP tools, ledger, tables, tests and the `phpoffice/phppresentation` package. Page PDF export and its styles stay.

Steps that write to or delete from production are confirmed first. The database is backed up before the tables are dropped.

## Constraints

- No new packages. Nothing new to install on the server.
- The repository is public: no client or partner names in code or tests.

## My calls (check these)

- Uploads are private to the user who added them, like tasks and reminders. Decks were visible to every user.
- The address is `/library`, because `/uploads/…` already serves page images. The menu still says Uploads.
- Starting categories are not pre-filled; the saved decks go into "Decks".
