# Bookkeeping Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Double-entry bookkeeping in Lore that prepares the Dutch BTW, ICP, OSS and income tax figures, reminds when to file, and is usable through MCP.

**Architecture:** All writing goes through one `Ledger` service (web and MCP share it). Each journal line stores which return box it counts in and the signed amount, so every return is a sum over lines and a reversal is a negation. Reports are plain arrays from service classes.

**Tech Stack:** Laravel 13, PHP 8.3+, Blade with Tailwind 4, laravel/mcp 1.3, PHPUnit 12. SQLite locally, PostgreSQL in production. No new packages.

**Spec:** `docs/superpowers/specs/2026-12-03-bookkeeping-design.md`

## Global Constraints

- Branch `feat/bookkeeping`; do not push or deploy.
- Money is integer euro cents everywhere; no floats.
- Books start `2026-11-25` (`config('bookkeeping.start_date')`); earlier dates are rejected.
- Every model except `JournalLine` and `Attachment` uses `BelongsToUser`; lines and attachments are only reached through a scoped entry. `exists` validation rules ignore global scopes, so ids are checked with scoped model queries.
- Saved entries, lines and attachments are never updated or deleted. No delete routes.
- Read `testing-best-practices` and `laravel-best-practices` before writing code; create files with `php artisan make:*`; run `vendor/bin/pint --dirty --format agent` before each commit.
- The repository is public: tests and fixtures use made-up names, numbers and amounts.
- Domain classes live in `app/Services/Bookkeeping/`. No new base folders.

## Review Focus

- Amounts typed the Dutch way (`1.500,00`, `1500.00`, `€ 12`): parsed to the right cents; ambiguous or negative input rejected.
- Another user's account, entry or attachment id: refused on web and MCP.
- The same form submitted twice, or two entries at once: numbers stay unique and sequential.
- A reminder the user deleted or already completed: not recreated or reopened by the daily command.
- Text starting with `=`, `+`, `-` or `@` in the CSV export: not run as a formula.

---

### Task 1: Confirm the tax rules

**Files:** Modify: the spec.

- [ ] **Step 1:** Confirm each item under "Checks before release" on belastingdienst.nl (use the `web-fetch` agent type or search). Record the URL next to each.
- [ ] **Step 2:** If a rule differs, change the spec and the values in Tasks 3 to 5, and tell the user. If one cannot be confirmed, say so; do not mark it confirmed.
- [ ] **Step 3:** Commit spec and plan: `git commit -m "docs: bookkeeping design and plan"`

### Task 2: Accounts, journal and posting

**Files:**
- Create: `config/bookkeeping.php`, one migration for `ledger_accounts`, `journal_entries`, `journal_lines`
- Create: `app/Models/{LedgerAccount,JournalEntry,JournalLine}.php`, factories for the first two
- Create: `app/Services/Bookkeeping/{Money,ChartOfAccounts,Ledger}.php`
- Test: `tests/Feature/BookkeepingLedgerTest.php`

**Interfaces (Produces):**
- `Money::parse(string $input): int`, `Money::format(int $cents): string` (Dutch notation)
- `ChartOfAccounts::ensureFor(User $user): void`, `ChartOfAccounts::account(User $user, string $code): LedgerAccount`
- Codes: 0100 equipment, 0500 equity, 0510 private, 1000 bank, 1300 debtors, 1500 BTW deductible, 1510 BTW owed, 1520 BTW settlement, 1600 creditors, 8000 revenue, 4000 software and hosting, 4100 office, 4200 travel, 4300 other costs
- `ledger_accounts`: user_id, code, name, type (asset|liability|equity|income|expense); unique (user_id, code)
- `journal_entries`: user_id, year, number, date, description, counterparty, country (2), vat_number, invoice_number, treatment, supply (goods|services|digital), foreign_rate (basis points), reverses_id, settles_id, request_key; unique (user_id, year, number) and (user_id, request_key)
- `journal_lines`: journal_entry_id, ledger_account_id, debit, credit, box (string, nullable), box_role (base|tax, nullable), box_amount (signed int, nullable)
- `Ledger::post(User $user, array $entry, array $lines): JournalEntry`, where `$lines` is `list<array{account: string, debit?: int, credit?: int, box?: string, box_role?: string, box_amount?: int}>` and `account` is a code

- [ ] **Step 1: Write failing tests**

```php
// Money
$this->assertSame(150000, Money::parse('1.500,00'));
$this->assertSame(150000, Money::parse('1500.00'));
$this->assertSame(1200, Money::parse('€ 12'));
// '', '-5', '1.500', '12,345', 'abc' each throw InvalidArgumentException
```

Also: `test_an_unbalanced_entry_is_refused` (debit 100, credit 99 throws, nothing saved); `test_dates_before_the_start_are_refused` (`2026-11-24`); `test_numbers_run_per_user_per_year` (1, 2, then 1 in 2027; second user starts at 1); `test_the_same_request_key_books_once`; `test_an_account_with_lines_cannot_be_deleted`; `test_another_users_account_cannot_be_posted_to`.

- [ ] **Step 2:** Run `php artisan test --compact tests/Feature/BookkeepingLedgerTest.php`. Expected: FAIL.
- [ ] **Step 3: Implement.** `post` runs in a transaction, locks the user row (`lockForUpdate`) before taking the next number, requires at least two lines, each with exactly one of debit or credit above zero, and returns the existing entry for a repeated `request_key`. Validation failures throw `ValidationException`.
- [ ] **Step 4:** Run the tests. Expected: PASS.
- [ ] **Step 5:** Commit: `feat: ledger accounts and double-entry posting`

### Task 3: Income, expenses, payment and correction

**Files:**
- Create: `app/Services/Bookkeeping/{BtwTreatment,Bookings}.php`
- Test: `tests/Feature/BookkeepingEntriesTest.php`

**Interfaces:**
- Consumes: `Ledger::post`
- Produces: string enum `BtwTreatment` with `label()`, `isSale()`, `boxes()`:

| Case | Value | Boxes |
|---|---|---|
| SaleNlHigh / SaleNlLow | sale_nl_21 / sale_nl_9 | 1a / 1b (base and tax); also private customers charged Dutch BTW |
| SaleNlZero | sale_nl_zero | 1e (base) |
| SaleEuBusiness | sale_eu_business | 3b (base) |
| SaleOutsideEuGoods | sale_export_goods | 3a (base) |
| SaleUntaxed | sale_untaxed | none (services outside the EU) |
| SaleOss | sale_oss | OSS (base and tax), never part of the BTW return totals |
| PurchaseNl | purchase_nl | 5b (tax) |
| PurchaseNlReverse | purchase_nl_reverse | 2a (base and tax), 5b |
| PurchaseNonEuReverse | purchase_non_eu | 4a (base and tax), 5b |
| PurchaseEuReverse | purchase_eu | 4b (base and tax), 5b |
| PurchaseNone | purchase_none | none |

- `Bookings::income(User $user, array $data): JournalEntry` and `expense(...)`. `$data`: date, description, counterparty, country, vat_number?, invoice_number?, treatment, supply?, amount (cents excl. BTW), btw? (cents, overrides the computed value), rate? (21 or 9, purchases), foreign_rate? (OSS), category (account code), paid (`bank`|`private`|`unpaid`), request_key?
- `Bookings::settle(JournalEntry $entry, string $date, string $paid): JournalEntry`
- `Bookings::reverse(JournalEntry $entry, ?string $date = null): JournalEntry`

- [ ] **Step 1: Write failing tests.** A data provider with one case per row above, asserting the lines. Example, EU reverse-charged purchase of 10000 cents:

```php
$this->assertSame([
    ['4000', 10000, 0, '4b', 'base', 10000],
    ['1600', 0, 10000, null, null, null],
    ['1500', 2100, 0, '5b', 'tax', 2100],
    ['1510', 0, 2100, '4b', 'tax', 2100],
], $this->linesOf($entry));
```

Also: BTW computed half-up (`amount 999, rate 21` gives 210); `btw` override wins; EU business sale without `vat_number` or with country NL refused; OSS sale needs an EU country other than NL, `supply` and `foreign_rate`; `private` pays from or to 0510; unpaid goes to 1300/1600 and `settle` clears it once only; `reverse` negates debit, credit and `box_amount`, links `reverses_id`, refuses a second reversal, a reversal of a reversal, and an entry with an unreversed settlement.

- [ ] **Step 2:** Run `php artisan test --compact tests/Feature/BookkeepingEntriesTest.php`. Expected: FAIL.
- [ ] **Step 3: Implement.** `reverse` defaults to the original date (Task 5 changes this to today when that quarter is filed).
- [ ] **Step 4:** Run the tests. Expected: PASS.
- [ ] **Step 5:** Commit: `feat: income, expense, settlement and reversal`

### Task 4: Reports

**Files:**
- Create: `app/Services/Bookkeeping/{VatReturn,YearReport}.php`
- Test: `tests/Feature/BookkeepingReportsTest.php`

**Interfaces (Produces):**
- `VatReturn::for(User $user, int $year, int $quarter): array{boxes: array<string, array{base: ?int, tax: ?int}>, due: int, deductible: int, total: int, icp: list<array{vat_number: string, country: string, goods: int, services: int}>, oss: list<array{country: string, rate: int, base: int, tax: int}>, partial: bool}`. Box and total values are whole euros; ICP goods and services whole euros; OSS values cents.
- `VatReturn::distanceSalesTotal(User $user, int $year): int` (cents)
- `YearReport::for(User $user, int $year): array{income: array, expenses: array, profit: int, assets: array, liabilities: array, equity: array, result_to_date: int, large_equipment_costs: Collection, partial: bool}`

- [ ] **Step 1: Write failing tests:** owed boxes round down (`2199` cents gives 21) and 5b rounds up (`2101` gives 22), also when negative (`-2150` gives -22 owed, -21 deductible); `total = due - deductible`; OSS lines are absent from `boxes`; ICP groups by VAT number, split goods and services; `partial` true for 2026 Q4 and year 2026, false for 2027; distance sales counts digital and goods sales to EU individuals outside NL (treatments sale_nl_21, sale_nl_9, sale_oss with `supply` digital or goods, country in EU, no vat_number), so `1000001` is over the limit of `1000000`; balance sheet balances (`assets == liabilities + equity + result_to_date`) and includes earlier years; an expense of 45000 cents or more in a cost account whose treatment is a purchase is listed in `large_equipment_costs`; another user's entries never counted.
- [ ] **Step 2:** Run `php artisan test --compact tests/Feature/BookkeepingReportsTest.php`. Expected: FAIL.
- [ ] **Step 3: Implement.** Sum `box_amount` grouped by box and role, through `whereHas('entry')` with the user and date range. No closing entries; `result_to_date` is all income minus all expenses up to 31 December.
- [ ] **Step 4:** Run the tests. Expected: PASS.
- [ ] **Step 5:** Commit: `feat: BTW, ICP, OSS and year reports`

### Task 5: Tax periods, filing and reminders

**Files:**
- Create: migration `tax_periods`, `app/Models/TaxPeriod.php` and factory, `app/Services/Bookkeeping/TaxCalendar.php`, `app/Console/Commands/SyncTaxPeriods.php`
- Modify: `app/Services/Bookkeeping/{Ledger,Bookings}.php`, `routes/console.php`
- Test: `tests/Feature/BookkeepingFilingTest.php`

**Interfaces:**
- `tax_periods`: user_id, kind (btw|icp|oss|income_tax), year, quarter (0 for income tax), due_on, reminder_id (nullOnDelete), reminded_at, filed_at, snapshot (json); unique (user_id, kind, year, quarter)
- `TaxCalendar::sync(User $user): void`, `ensure(User $user, string $kind, int $year, int $quarter): TaxPeriod`, `markFiled(TaxPeriod $period): void`
- Command `bookkeeping:periods`, scheduled daily, for every user who has ledger accounts

- [ ] **Step 1: Write failing tests** (with `travelTo('2026-12-03')`):
  - An open reminder `File quarterly BTW (VAT) return: Q4 2026 (due 31 Jan)` is linked to BTW 2026 Q4: reminder count unchanged, `due_at` unchanged.
  - Without one, a reminder is created at 09:00 seven days before the due date. BTW and OSS due: last day of the month after the quarter. ICP: same. Income tax for 2026: `2027-05-01`.
  - `sync` twice makes no duplicates; a deleted or completed reminder is not recreated or reopened (`reminded_at` is set).
  - Periods reach a year ahead; ICP and OSS appear only after the first such sale.
  - `markFiled` stores the report as `snapshot`, completes the reminder, and refuses a second time or a quarter that has not ended.
  - After filing, a boxed entry dated in that quarter is refused; an unboxed one is accepted; `reverse` dates itself today.
  - Completing the reminder leaves `filed_at` null.
- [ ] **Step 2:** Run `php artisan test --compact tests/Feature/BookkeepingFilingTest.php`. Expected: FAIL.
- [ ] **Step 3: Implement.** Existing reminders match `/^File quarterly BTW \(VAT\) return: Q([1-4]) (\d{4})/` for the same user. Marking the BTW, ICP or OSS period of a quarter filed locks boxed entries for that quarter. `Ledger::post` calls `ensure` for ICP or OSS when needed and does the lock check inside its transaction. The command runs without the owner scope, so it passes `user_id` explicitly.
- [ ] **Step 4:** Run the tests. Expected: PASS.
- [ ] **Step 5:** Commit: `feat: filing periods, locking and reminders`

### Task 6: Entry screens

**Files:**
- Create: `app/Http/Controllers/BookkeepingEntryController.php`, `resources/views/bookkeeping/{index,form,show}.blade.php`
- Modify: `routes/web.php`, `app/Support/NavMenu.php` (`'bookkeeping' => ['label' => 'Bookkeeping', 'route' => 'bookkeeping.index', 'pattern' => 'bookkeeping.*']`, last)
- Test: `tests/Feature/BookkeepingScreensTest.php`

**Interfaces:**
- Consumes: `Bookings`, `Ledger`, `ChartOfAccounts::ensureFor` (called on every bookkeeping page)
- Routes, inside the signed-in group: `bookkeeping.index` (GET `bookkeeping`, filters year, quarter, account, party), `bookkeeping.create` (GET `bookkeeping/new/{type}`, type income|expense|journal), `bookkeeping.store`, `bookkeeping.show`, `bookkeeping.settle`, `bookkeeping.reverse` (POST; redirects to a create form pre-filled from the original)

- [ ] **Step 1: Write failing tests:** posting `amount => '1.500,00'` books 150000; a bad amount returns a field error and keeps old input; the form carries a hidden `request_key` and a double post books once; another user's entry id gives 404 on show, settle and reverse; no update or delete route exists; the nav shows Bookkeeping.
- [ ] **Step 2:** Run `php artisan test --compact tests/Feature/BookkeepingScreensTest.php`. Expected: FAIL.
- [ ] **Step 3: Implement,** following `reminders/index.blade.php` and `x-layouts.app` styling. Beside the treatment choice on the income form, explain the private-customer rules from the spec (as confirmed in Task 1).
- [ ] **Step 4:** Run the tests and `NavMenuTest`; run `npm run build`. Expected: PASS.
- [ ] **Step 5:** Commit: `feat: bookkeeping entry screens`

### Task 7: Return, year and account screens

**Files:**
- Create: `app/Http/Controllers/BookkeepingReportController.php`, `app/Http/Controllers/LedgerAccountController.php`, `resources/views/bookkeeping/{return,year,accounts}.blade.php`
- Modify: `routes/web.php`
- Test: add to `BookkeepingScreensTest.php`

**Interfaces:** Consumes `VatReturn`, `YearReport`, `TaxCalendar`. Routes: `bookkeeping.return` (GET `bookkeeping/return/{year}/{quarter}`), `bookkeeping.file` (POST per period), `bookkeeping.year`, `bookkeeping.accounts` with store and rename.

- [ ] **Step 1: Write failing tests:** the return shows each box and links it to its entries; shows the partial warning for 2026 Q4, the ICP and OSS tables, the 10,000 euro warning when passed, and a note that a large correction needs a suppletie; a filed period shows the stored snapshot; filing another user's period gives 404; the year page shows profit, balance sheet and the 450 euro warning; accounts can be added and renamed but codes in the starter chart keep their code and type.
- [ ] **Step 2:** Run the tests. Expected: FAIL.
- [ ] **Step 3: Implement.** The period reminder's notes get the URL of its screen (`route('bookkeeping.return', …)`, or the year screen for income tax), appended once, keeping existing notes.
- [ ] **Step 4:** Run the tests; `npm run build`. Expected: PASS.
- [ ] **Step 5:** Commit: `feat: BTW return, year report and accounts screens`

### Task 8: Attachments, export and backup

**Files:**
- Create: migration `journal_attachments`, `app/Models/Attachment.php` (table `journal_attachments`), `app/Http/Controllers/AttachmentController.php`, `app/Services/Bookkeeping/YearExport.php`
- Modify: `app/Console/Commands/BackupDatabase.php`, `routes/web.php`, `bookkeeping/{show,year}.blade.php`, `README.md` (backup sentence)
- Test: `tests/Feature/BookkeepingAttachmentTest.php`, `tests/Feature/BackupTest.php`

**Interfaces:** `journal_attachments`: journal_entry_id, path, original_name, sha256. `YearExport::zip(User $user, int $year): string` (temp file path). Routes `bookkeeping.attachments.store`, `.show`, `bookkeeping.export`.

- [ ] **Step 1: Write failing tests:** pdf, png, jpg, jpeg, webp up to 10240 KB accepted, html and svg refused; files land under `bookkeeping/{user_id}/` on the `local` disk with a random name; another user gets 404; no delete route; the zip holds `entries.csv` (one row per line) and the attachments; a description `=1+1` is written as `'=1+1` while negative amounts stay numbers; `lore:backup` also writes `lore-<stamp>-files.zip` containing the attachments and prunes those with the same `--keep`.
- [ ] **Step 2:** Run both test files. Expected: FAIL.
- [ ] **Step 3: Implement,** serving files with the headers `UploadController::show` uses.
- [ ] **Step 4:** Run both test files. Expected: PASS.
- [ ] **Step 5:** Commit: `feat: receipts, year export and attachment backup`

### Task 9: MCP tools

**Files:**
- Create in `app/Mcp/Tools/`: `ListAccountsTool`, `ListEntriesTool`, `GetEntryTool`, `CreateIncomeTool`, `CreateExpenseTool`, `CreateJournalEntryTool`, `ReverseEntryTool`, `GetVatReturnTool`, `GetYearReportTool`
- Modify: `app/Mcp/Servers/LoreServer.php`, `app/Mcp/Presenter.php` (`entry(JournalEntry $entry): array`)
- Test: add to `tests/Feature/McpServerTest.php`

**Interfaces:** Tool inputs take amounts as decimal strings parsed by `Money::parse`; outputs give amounts as formatted euros. Read tools are `#[IsReadOnly]`.

- [ ] **Step 1: Write failing tests:** create-expense then get-vat-return shows the amount in 4b and 5b; reverse-entry nets it to zero; another user's entry id errors in get and reverse; a booking into a filed quarter errors; `tools/list` has no delete, edit or file tool for bookkeeping.
- [ ] **Step 2:** Run `php artisan test --compact tests/Feature/McpServerTest.php`. Expected: FAIL.
- [ ] **Step 3: Implement** like `ListTasksTool`. Add to the server instructions: what bookkeeping holds; confirm date, amount and BTW treatment with the user before booking; entries are corrected only by reversal; filing is done by the user in the web app.
- [ ] **Step 4:** Run `php artisan test --compact`. Expected: all PASS.
- [ ] **Step 5:** Commit: `feat: bookkeeping MCP tools`

## After the plan

Deploying is a separate, confirmed step: database backup, migrate, build assets, and the user raises the server upload limit with sudo.
