# Hour Registration Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: superpowers:executing-plans. Steps use checkbox (`- [ ]`) syntax.

**Goal:** Log hours for the urencriterium and per-client billing, in the web app and over MCP.

**Architecture:** `Client` and `TimeEntry` models; all rules in `App\Services\Hours\HoursLog`, which web controllers and MCP tools share. Billing books through the existing `EntryForm`/`Bookings`.

**Tech Stack:** Laravel, Blade, laravel/mcp, PHPUnit, dompdf.

**Spec:** docs/superpowers/specs/2026-12-03-hour-registration-design.md

## Global Constraints
- Money is integer cents, durations whole minutes (1 to 1,440; a day cannot pass 24 hours).
- Admins only: menu, screens, tools. Models use `BelongsToUser`.
- Target 1,225 hours per calendar year; no lock on old dates.
- Amount = sum(minutes × rate) / 60, rounded once.
- No new dependencies. Commit only when the user asks (replaces the per-task commit step).

## Review Focus
- Form for billing hours is submitted twice: one entry, hours linked once.
- Hours edited or added between opening the billing form and saving: edited ones refuse; later ones stay unbilled.
- Typed durations "0", "25", "1:75", "abc": refused with a message.
- Another user's client or entry id: not found.
- CSV text starting with `=`: not run as a formula.

### Task 1: Data and rules
**Files:** migration `create_hours_tables`; `app/Models/{Client,TimeEntry}.php` + factories; `app/Services/Hours/{Duration,HoursLog,HoursReminder}.php`; modify `Bookings::replace`, `SyncTaxPeriods`; test `tests/Feature/HoursLogTest.php`.

**Produces:**
- `Duration::parse(string): int`, `Duration::format(int): string`
- `HoursLog::addClient(User, array): Client`, `updateClient(Client, array): Client` (name, rate cents, country, vat_number, archived)
- `HoursLog::log(User, array): TimeEntry`, `update(TimeEntry, array): TimeEntry`, `delete(TimeEntry): void` (date, minutes, description, client_id, billable, rate, request_key)
- `HoursLog::unbilled(Client, string $until): Collection`, `amount(Collection): int`, `fingerprint(Collection): string`
- `HoursLog::bill(User, string $fingerprint, Client, string $until, ?string $requestKey, callable $book): JournalEntry`
- `HoursLog::markBilled(Client, string $until): int`, `unmarkBilled(TimeEntry): void`
- `HoursLog::summary(User, int $year): array`
- `TimeEntry::state(): string` (`not_billable|unbilled|billed`), scopes `unbilled`, `billed`
- `HoursReminder::ensure(User): void` (column `users.hours_reminded_at`)

- [ ] Write failing tests: states, billing, delete/edit of income entry, double billing, rounding, rate copy, day limit, summary, reminder once
- [ ] Implement; `php artisan test --compact tests/Feature/HoursLogTest.php` passes

### Task 2: Web screens and export
**Files:** `HoursController`, `ClientController`, `Api/HoursPdfController`; `resources/views/hours/*`; `routes/{web,api}.php`; `NavMenu`; `BookkeepingEntryController` + `bookkeeping/form.blade.php` (hidden `hours_client`, `hours_until`, `hours_fingerprint`); test `tests/Feature/HoursScreensTest.php`.

**Routes:** `hours.{index,store,edit,update,destroy,bill,unmark,csv,pdf}`, `hours.clients.{index,store,update}`, `api.hours.report`.

- [ ] Failing tests: log by form, prefill and book, admin only, ownership, CSV
- [ ] Implement; tests pass

### Task 3: MCP
**Files:** `app/Mcp/Tools/{ListClients,AddClient,UpdateClient,LogHours,ListHours,UpdateHours,DeleteHours,GetHoursSummary,BillHours,MarkHoursBilled,HoursPdf}Tool.php`; `Presenter`; `LoreServer`; test `tests/Feature/HoursMcpTest.php`.

- [ ] Failing tests for each tool; implement; tests pass
- [ ] `vendor/bin/pint --dirty --format agent`, then full `php artisan test --compact`
