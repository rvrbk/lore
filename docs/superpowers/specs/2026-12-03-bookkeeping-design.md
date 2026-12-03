# Bookkeeping in Lore: design

Date: 2026-12-03. Status: approved 2026-12-03.

## Intent

An eenmanszaak that charges BTW and invoices business and private clients in and outside the Netherlands keeps its income and expenses in Lore, so that the figures are ready when tax returns are due.

## Goals

- Double-entry bookkeeping, usable without knowing debit and credit for everyday entries.
- Quarterly BTW return and ICP list, filled in per box, ready to copy into Mijn Belastingdienst.
- Yearly profit and loss and balance sheet for the income tax return.
- Reminders for when to file, reusing the BTW reminders that already exist.
- The same actions available through the Lore MCP server.

## Start date

The books start on 25 November 2026, with opening balances on that date. Nothing earlier is entered. The Q4 2026 return screen warns that it only covers 25 November to 31 December, so any earlier sales or costs in that quarter must be added by hand before filing. The 2026 year report is partial in the same way.

## Non-goals

- Submitting anything to the Belastingdienst. The user files by hand. The return figures are produced by one service class as plain data, so that a submitter can be added later.
- Creating or sending invoices, payment chasing, bank imports.
- Depreciation schedules, investment deduction, private-use BTW correction (box 1d), hours log, the private part of the income tax return, KOR, foreign currency conversion (amounts are entered in euros).

## Anti-goals

- A figure on a return that cannot be traced to its entries.
- A booked or filed figure that can change without a visible trail.
- Losing a receipt.

## Approaches

| Approach | Trade-off |
|---|---|
| A. Income and expense book | Smallest; no balance sheet. |
| B. A plus invoicing | One place for everything; much more to build. |
| C. Double-entry (chosen by the user) | Complete, with balance sheet; more concepts and code. |

Filing: **Lore prepares, the user submits** (chosen by the user). A paid intermediary was not researched. An own Digipoort connection needs a PKIoverheid certificate, SBR messages and yearly format updates.

## Access

Bookkeeping is for admins only (added 2026-12-03): the menu item, every screen, the MCP tools and the daily reminders. Each admin still sees only their own books.

## Edit and delete (added 2026-12-03)

Chosen by the user over real edit and delete: **edit** reverses the entry and books the new version in one step, carrying receipts; **delete** reverses it. A same-date pair is hidden from lists unless asked for. Filed periods stay locked. Booked rows are still never changed or removed. MCP also adds and renames accounts and gives single-use links to the report PDFs.

## Design

### Data

Money is stored as integer euro cents. All models use `BelongsToUser`, so each user sees only their own books.

- **Account**: code, name, type (asset, liability, equity, income, expense). A fixed starter chart is created on first use (bank, private deposits and withdrawals, equity, BTW owed, BTW deductible, BTW settlement, creditors, debtors, equipment, revenue, and common cost accounts). The user can add and rename accounts; an account with lines cannot be deleted.
- **JournalEntry**: date, sequential number per user per year, description, counterparty, counterparty country, counterparty VAT number, external invoice number, BTW treatment, reversal-of link.
- **JournalLine**: entry, account, debit or credit amount, return box (nullable). Debits must equal credits.
- **Attachment**: entry, stored file, original name, checksum.
- **TaxPeriod**: kind (BTW quarter, ICP quarter, income tax year), year, quarter, due date, reminder, filed date, snapshot of the filed figures.

### Entering

Three forms: **income**, **expense**, and **journal entry** (free lines, for opening balances, transfers, private deposits and withdrawals, tax payments, depreciation done by hand). Income and expense forms ask for date, party, amount, BTW treatment, category and whether it is paid; Lore writes the lines. Unpaid items go to debtors or creditors and are settled with one click.

### BTW treatments

| Treatment | Boxes |
|---|---|
| Sale NL 21% / 9% | 1a / 1b |
| Sale NL 0% or BTW reverse charged | 1e |
| Sale to EU business | 3b and ICP (VAT number required; goods or services) |
| Sale outside EU, goods | 3a |
| Sale outside EU, services | no box, counts as revenue |
| Sale to a private individual, Dutch BTW charged | 1a / 1b |
| Sale to an EU individual, taxed in their country (OSS) | not on the BTW return; OSS overview |
| Sale to an individual outside the EU, not taxed in NL | no box, counts as revenue |
| Goods exported to an individual outside the EU | 3a |
| Purchase NL with BTW | 5b |
| Purchase NL, reverse charged to you | 2a and 5b |
| Purchase from outside EU, reverse charged | 4a and 5b |
| Purchase from EU, reverse charged | 4b and 5b |
| No BTW | none |

**Private individuals abroad.** Most services are taxed in the Netherlands. Digital services and distance sales of goods to EU individuals are also taxed in the Netherlands up to 10,000 euros a year across all EU countries together; above that, or by choice, the customer's country's BTW applies and is reported through the one-stop shop (OSS). Some services to individuals outside the EU, such as advice and digital services, may not be taxed in the Netherlands (not confirmed). The user picks the treatment; the income form explains these rules next to the choice. For these sales Lore stores the customer's country and whether it is a digital service or distance sale, shows the running total against the 10,000 euros and warns when it is passed. OSS sales also store the foreign rate and BTW, and get a quarterly overview per country and rate to copy into the OSS return, with its own reminder (created when the first OSS sale is booked). Services taxed elsewhere under special rules, such as those tied to property or events abroad, are not supported.

Box amounts are rounded to whole euros (down for BTW owed, up for deductible). The ICP total may differ from box 3b by rounding; both are shown.

### Corrections and filing

- Entries are never edited or deleted once saved. "Correct" creates a reversing entry and opens a new one pre-filled. Attachments can be added later, not removed.
- Marking a quarter filed stores a snapshot and locks it: no new entry may carry a BTW box dated in it. A late item is dated in the current quarter. Marking the income tax return filed closes that year to every entry. If the BTW difference is more than 1,000 euros, a supplementary return (suppletie) is made by hand; the screen says so.
- Records are kept; there is no purge. The legal retention period is 7 years.

### Screens

A "Bookkeeping" item in the navigation: entries (filter by year, quarter, account, party), BTW return per quarter (each box clickable down to its entries, ICP list, "mark filed"), year report (profit and loss, balance sheet, a warning on equipment purchases of 450 euros or more booked as costs), accounts, and a year export (CSV plus attachments in a zip).

### Reminders

- Existing open reminders titled "File quarterly BTW (VAT) return: Qn YYYY" are linked to their quarter, not duplicated. Their date is left as it is.
- A daily command creates periods and missing reminders up to a year ahead: BTW (due the last day of the month after the quarter), ICP (same date, only if the quarter has EU sales, created when the first one is booked), income tax (due 1 May of the next year). Each is set one week before the due date.
- Marking a period filed completes its reminder. Completing a reminder does not mark anything filed.

### MCP

Tools: list accounts, list entries, get entry, create income, create expense, create journal entry, reverse entry, get BTW return (with ICP and OSS overviews), get year report. No delete, edit or mark-filed tool. The server instructions say to confirm amounts and BTW treatment with the user before booking. Added later: mark as paid, a `request_key` on the create tools, and attaching a receipt through a signed, single-use upload link valid for 10 minutes (the file is not passed through MCP). The same supplier invoice number cannot be booked twice until reversed.

### Attachments and backups

- Private disk, PDF and images, served only to their owner.
- Uploads are currently **not** in `lore:backup`. This work adds bookkeeping attachments to the daily backup.
- Production upload limit is about 1 MB; raising it needs sudo on the server, done by the user. Backups on the same server do not protect against losing the server, so the year export is the off-site copy.

## Rule checks (done 2026-12-03)

[Toelichting btw-aangifte 2026]: https://download.belastingdienst.nl/belastingdienst/docs/toelichting_bij_btw_aangifte_ob0731t63fd.pdf

| Rule | Result | Source |
|---|---|---|
| Boxes 1a, 1b, 1e, 2a, 3a, 3b, 4a, 4b, 5b; OSS turnover stays off the return | Confirmed | [Toelichting btw-aangifte 2026] |
| Whole euros, rounding in your favour | Confirmed | [Toelichting btw-aangifte 2026] |
| Errors up to 1,000 euros of BTW go in the next return; above that a suppletie | Confirmed | [Toelichting btw-aangifte 2026] |
| EU services count in the period of delivery, EU goods by invoice date | Confirmed | [Toelichting btw-aangifte 2026] |
| BTW return due the last day of the month after the quarter | Confirmed | https://www.belastingdienst.nl/wps/wcm/connect/nl/btw/content/uiterste-aangifte-en-betaaldatums |
| OSS due the last day of the month after the quarter | Confirmed | https://www.belastingdienst.nl/wps/wcm/connect/nl/btw/content/btw-melden-eenloketsysteem |
| 10,000 euro threshold, excluding BTW, per calendar year | Confirmed | https://www.belastingdienst.nl/wps/wcm/connect/nl/btw/content/btw-diensten-particulieren |
| Income tax usually due before 1 May; the invitation letter decides | Confirmed | https://www.belastingdienst.nl/wps/wcm/connect/nl/belastingaangifte/content/wanneer-moet-ik-aangifte-doen |
| Assets of 450 euros or more (excl. BTW) are depreciated | Confirmed | https://ondernemersplein.overheid.nl/geldzaken-en-belastingen/aftrekposten-en-fiscale-regelingen/afschrijven/ |
| ICP deadline for quarterly filers | **Not confirmed**: sources disagree. Lore uses the earlier date, the same as the BTW return | |
| Services to private individuals outside the EU | **Not confirmed**. The user chooses the treatment; check with an adviser | |
| Deadlines on a weekend | **Not confirmed**. Lore does not move them | |

## Testing

Feature tests for: balanced entries, each BTW treatment to its boxes, the 10,000 euro warning, the OSS overview, rounding, reversal, quarter locking, ownership between users, reminder linking without duplicates, and each MCP tool.

## Left to the builder

Table and class names, page layout within existing Lore styling, the starter chart's account codes, and the split into implementation steps.
