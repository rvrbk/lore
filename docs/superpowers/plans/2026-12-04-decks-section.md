# Decks Section Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A Decks section with a shared ledger, form-built slides, PDF and PowerPoint export, and MCP tools.

**Architecture:** Three new tables. A renderer turns a deck's slides into the same `{layout, intro, sections}` shape the current slide view already draws; the PowerPoint builder reads that shape too. The page-based decks are removed.

**Tech Stack:** Laravel 13, Blade, Laravel MCP 1.3, `phpoffice/phppresentation` ^1.2, PHPUnit 12.

**Spec:** `docs/superpowers/specs/2026-12-04-decks-section-design.md`

## Global Constraints

- Layouts: `text`, `cover`, `statement`, `cards`, `steps`, `columns`, `gallery`; only the last four split on `###`.
- Styles are `App\Support\PdfStyle`.
- The only new dependency is `phpoffice/phppresentation`.
- Raw HTML stays stripped: render only through `Page::render`.
- Any logged-in user may use the section; guests are redirected to login.
- No MCP delete tool. No client or partner names in code or tests.
- Create files with `php artisan make:*`; models get factories. Run `vendor/bin/pint --dirty --format agent` before each commit.

## Review Focus

- Deleting a ledger entry in use is refused and names the decks (Task 2).
- Moving the first slide up or the last down changes nothing (Task 3).
- A slide id belonging to another deck returns 404 (Task 3).
- A missing, remote or non-Lore image does not break the PowerPoint, and nothing is fetched over the network (Task 4).
- Text with `&`, `<`, emoji and accents produces a PowerPoint that still opens (Task 4).

---

### Task 1: Data and slide rendering

**Files:**
- Create: migration `create_deck_tables`; `app/Models/{LedgerEntry,Deck,DeckSlide}.php` with factories; `app/Support/SlideRenderer.php`
- Test: `tests/Feature/SlideRendererTest.php`

**Interfaces — Produces:**
- `ledger_entries`: `title` (unique), `body` text, `position`. `decks`: `title`, `style`, `created_by` nullable, null on delete. `deck_slides`: `deck_id` cascade, `position`, `layout`, `ledger_entry_id` nullable, restrict on delete, `body` text nullable.
- `Deck::slides(): HasMany` ordered by position then id; `Deck::$casts` `style => PdfStyle`; `DeckSlide::entry(): BelongsTo`; `LedgerEntry::slides(): HasMany`.
- `SlideRenderer::LAYOUTS`, `SlideRenderer::render(Deck $deck): array` of `array{layout: string, intro: string, sections: array<int, string>}`.

Entry body comes first, prefixed `## <title>` unless it starts with `#`/`##`; own text follows. The `###` split ignores code fences (move `split` from `app/Support/Deck.php`).

- [ ] **Step 1: Failing tests**
  - `test_a_slide_shows_its_ledger_entry_then_its_own_text_and_follows_edits`: intro contains `<h2>Vision</h2>`, matches `/Old.*Extra/s`; after updating the entry, contains `New`.
  - `test_only_side_by_side_layouts_split_on_third_level_headings`: `cards` → 2 sections; `text` → `[]` and `<h3>` in intro.
  - `test_a_heading_inside_a_code_fence_does_not_start_a_section`.
- [ ] **Step 2:** `php artisan test --compact tests/Feature/SlideRendererTest.php` — fails, classes missing.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Same command passes.
- [ ] **Step 5:** Commit `feat: store decks, slides and a shared ledger`.

---

### Task 2: Menu and ledger screens

**Files:**
- Create: `app/Http/Controllers/LedgerController.php`, `resources/views/decks/ledger/{index,form}.blade.php`
- Modify: `routes/web.php`, `app/Support/NavMenu.php`
- Test: `tests/Feature/LedgerTest.php`

**Interfaces — Produces:** routes `decks.ledger.{index,create,store,edit,update,destroy,move}` under `decks/ledger`; `move` takes `direction` = `up|down`. Nav item `'decks' => ['label' => 'Decks', 'route' => 'decks.index', 'pattern' => 'decks.*']`. In this task `decks.index` redirects to the ledger; Task 3 replaces it with the deck list.

Validation: `title` required, max 200, unique; `body` nullable string. New entries go last. The form reuses `partials.markdown-editor`.

- [ ] **Step 1: Failing tests**: create/edit/list round trip; duplicate title → `assertSessionHasErrors('title')`; move swaps order; deleting an unused entry removes it; deleting a used one keeps it and shows the deck's title; guest redirected to `login`.
- [ ] **Step 2:** Run the file — fails, routes undefined.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run the file and the nav tests (`--filter=Nav`) — pass.
- [ ] **Step 5:** Commit `feat: add the Decks menu and the shared ledger`.

---

### Task 3: Deck screens, presenting, and removing page decks

**Files:**
- Create: `app/Http/Controllers/DeckController.php`, `app/Http/Controllers/DeckSlideController.php`, `resources/views/decks/{index,edit,present}.blade.php`
- Modify: `routes/web.php`, `resources/js/deck.js`, `PageController.php`, `pages/show.blade.php`, `app/Models/Page.php` (drop the `deck` template)
- Delete: `app/Support/Deck.php`, `resources/views/pages/deck.blade.php`, `tests/Feature/DeckTest.php`
- Test: `tests/Feature/DeckSectionTest.php`

**Interfaces:**
- Consumes: Task 1.
- Produces: routes `decks.{index,store,edit,update,destroy,duplicate,present}`, `decks.slides.{store,update,destroy,move}` (scoped bindings).

`present` is the current `pages/deck.blade.php` fed by `SlideRenderer`, exit link to `decks.edit`. `?print=1` opens the print dialog once fonts are loaded. The edit page lists each slide as a form (layout select, ledger entry select with "none", plain textarea) with Save, up, down, remove; it states that `###` starts a new box on the four side-by-side layouts. Buttons: Present, PDF (`present?print=1`).

- [ ] **Step 1: Failing tests**: create a deck and add a slide; present shows `layout-cover`, entry text and the style's domain, and strips `<script>`; move first up is a no-op, move second up swaps; updating another deck's slide through this deck → 404; duplicate copies slides and later edits to the copy leave the original; a page starting `deck: lore` shows `Export PDF` and no `Present`; guest redirected.
- [ ] **Step 2:** Run the file — fails.
- [ ] **Step 3:** Implement and delete the page-deck code.
- [ ] **Step 4:** `php artisan test --compact` and `npm run build` — pass. Print a sample deck with headless Chromium and look at it.
- [ ] **Step 5:** Commit `feat: build decks with forms and drop page-based decks`.

---

### Task 4: PowerPoint export

**Files:**
- Create: `app/Services/Decks/PowerPoint.php`
- Modify: `composer.json`, `DeckController.php`, `routes/web.php`, `decks/edit.blade.php`
- Test: `tests/Feature/DeckPowerPointTest.php`

**Interfaces:**
- Consumes: `SlideRenderer::render`, `PdfStyle`.
- Produces: `PowerPoint::build(Deck $deck): string` (path of a temporary `.pptx`); route `decks.pptx`, downloading `<slug>.pptx` and deleting the temporary file after sending.

16:9 slides. Rendered HTML is read with `DOMDocument` (UTF-8) into headings, paragraphs and lists (bold, italic, links kept), tables (native), images, and code as plain text. Images are read only from `uploads/<filename>` on the local disk. Layouts: `cover` and `statement` use the band/accent background; the four side-by-side layouts place sections in columns; colours, logo and web address from `PdfStyle`.

- [ ] **Step 1:** `composer require phpoffice/phppresentation:^1.2`.
- [ ] **Step 2: Failing tests** (open the download with `ZipArchive`): one `ppt/slides/slide<n>.xml` per slide; slide XML contains the heading, list text and table cell text; an uploaded JPEG appears under `ppt/media`; a remote and a missing image still give 200, with `Http::preventStrayRequests()`; `Ünï & <b> 🚀` leaves every slide XML loadable by `DOMDocument`.
- [ ] **Step 3:** Run — fails, route undefined.
- [ ] **Step 4:** Implement.
- [ ] **Step 5:** Run — passes. Convert a sample with `soffice --headless --convert-to pdf` if installed and look at it; otherwise record that it was not viewed.
- [ ] **Step 6:** Commit `feat: download a deck as PowerPoint`.

---

### Task 5: MCP tools

**Files:**
- Create: `app/Mcp/Tools/{ListLedger,SaveLedgerEntry,ListDecks,GetDeck,CreateDeck,UpdateDeck}Tool.php`
- Modify: `app/Mcp/Servers/LoreServer.php` (register, add a Decks paragraph to the instructions, raise `defaultPaginationLength` to 60)
- Test: `tests/Feature/DeckMcpTest.php`

**Interfaces:**
- `list-ledger-tool`: all entries with `id`, `title`, `body`.
- `save-ledger-entry-tool`: `id?`, `title`, `body`; creates without `id`, else updates.
- `list-decks-tool`: `id`, `title`, `style`, `slides` count.
- `get-deck-tool`: `id` → deck with slides `{layout, entry_id, body}` and `edit_url`.
- `create-deck-tool`: `title`, `style?` (default `verbeek-ug`), `slides?` array of `{layout, entry_id?, body?}`.
- `update-deck-tool`: `id`, `title?`, `style?`, `slides?` (replaces all slides, in a transaction).

- [ ] **Step 1: Failing tests** (follow `tests/Feature/McpServerTest.php`): save then list; duplicate title is an error; create with slides then get; update replaces slides; an unknown `entry_id` or layout is an error and leaves the deck unchanged; all six tools are listed.
- [ ] **Step 2:** Run — fails.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** `php artisan test --compact` — whole suite passes.
- [ ] **Step 5:** Commit `feat: read and write decks and the ledger over MCP`.
