# Hour registration in Lore: design

Date: 2026-12-03. Status: approved 2026-12-03, with a reminder to log hours added.

## Intent

Keep the worked hours next to the books, for two uses: showing that the urencriterium is met, and knowing what to bill each client.

## Goals

- Log hours in the web app and through the Lore MCP server.
- A yearly total of all hours worked, billable or not, against 1,225, with a dated and described list that can be exported.
- Clients with an hourly rate, and per client what has not been billed yet.
- Turn unbilled hours into an income entry, so hours and books cannot drift apart.

## Non-goals

Projects under a client, a start/stop timer, creating or sending invoices, travel or mileage registration, importing from other tools, the grotendeelscriterium (hours spent on a job next to the business).

## Anti-goals

- Hours billed twice, or marked billed with no way to see why.
- A billed amount that changes because a rate was changed later.
- A total towards 1,225 that cannot be traced to its entries.

## Approaches

| Approach | Trade-off |
|---|---|
| A. Flat log, client as free text | Smallest; typos split clients, no rates, billing tracked by hand. |
| B. Clients with rates and billing status (chosen by the user) | Hours tie into the books; more work than A. |
| C. B plus projects, timer, invoice PDFs | Everything in one place; invoicing is a large subject of its own. |

## Design

### Data

Both models use `BelongsToUser`. Money is integer cents and durations are whole minutes.

- **Client**: name (unique per user), hourly rate, country and VAT number (optional, to pre-fill income), archived flag. A client with hours is archived, not deleted.
- **TimeEntry**: date, minutes (1 to 1,440; a day's total cannot pass 24 hours), description (required), client (optional), billable, rate (copied from the client when logged, editable), link to the income entry that billed it, "billed outside Lore" date, request key.

An entry without a client is never billable. An entry with a client is billable unless switched off.

### States

| State | When |
|---|---|
| Not billable | No client, or billable switched off |
| Unbilled | Billable, no live income entry and not marked billed |
| Billed | Linked to an income entry that is not reversed, or marked billed |

Billed hours cannot be edited or deleted. Deleting the income entry makes its hours unbilled again. Editing the income entry moves the link to the new version, as receipts already move.

### Billing

- **Book as income**: pick a client and an "up to and including" date. The existing income form opens with client, country, VAT number, amount excluding BTW, and a description naming the period and total hours. Saving books the entry and links the hours in one transaction. BTW treatment and category are chosen on the form as now.
- The amount may be changed on the form (discount, rounding); the hours are still marked billed.
- If any of the hours were billed or changed in the meantime, saving is refused.
- The amount is the sum of minutes times rate, rounded to the cent once on the total.
- **Mark as billed**: for hours invoiced elsewhere or before the books started on 25 November 2026. No booking is made. It can be undone.

### Urencriterium

- Every entry counts, by calendar year, including hours before 25 November 2026. There is no lock on old dates.
- The year screen shows the total against 1,225, split into client and other work, and per month.
- The 1,225 hours are not reduced for a business that starts during the year. Source: Belastingdienst [urencriterium](https://www.belastingdienst.nl/wps/wcm/connect/bldcontentnl/belastingdienst/zakelijk/winst/inkomstenbelasting/inkomstenbelasting_voor_ondernemers/voorwaarden_urencriterium) (seen through a search summary on 2026-12-03, page not read in full).
- Acquisition, quotes, administration and the business website count; time only being available does not. The log form says so.
- Pregnancy leave (16 weeks count) is not calculated; the user logs those hours by hand. The 800-hour reduced criterion is not shown.
- Export: CSV and PDF of a year's entries (date, hours, client, description) with the total.
- Lore reports the figure. It does not decide whether a deduction applies.

### Screens

An "Hours" item in the navigation, admins only, like bookkeeping.

- **Overview**: year total against 1,225, unbilled per client with "Book as income" and "Mark as billed", quick log form, entry list filtered by year, month, client and state.
- **Clients**: add, rename, set rate, archive.

Time is typed as `1:30`, `1,5` or `1.5`.

### MCP

Admin only.

- List, add and update clients (including archive).
- Log hours (with `request_key`; client by name or id, an unknown name is refused rather than created), list entries with totals, update entry, delete entry.
- Hours summary: year total against 1,225 and unbilled per client.
- Bill hours: client, up-to date, treatment, category, paid, and optional amount; books the income and links the hours.
- Mark as billed, and undo.
- Single-use download link for the year's PDF, like the bookkeeping reports.

The server instructions say to confirm amount and BTW treatment before billing, and never to invent hours that the user did not state.

### Reminder

A weekly reminder, Friday 16:00, "Log your hours for this week", using the existing reminders (desktop and Telegram notifications). It is created once per admin, when the Hours screen is first opened, hours are first logged, or the daily bookkeeping command runs for someone who keeps books. The user can change or delete it; a deleted one does not come back. There is no warning about being behind on 1,225.

## Testing

Feature tests for: states and their transitions (billing, deleting and editing the income entry, mark and undo), no double billing, amount and rounding, rate changes, year totals, ownership and admin-only access, and each MCP tool.

## Left to the builder

Table and class names, page layout within existing Lore styling, and the split into implementation steps.
