<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\AddAccountTool;
use App\Mcp\Tools\AddCalendarFeedTool;
use App\Mcp\Tools\AddClientTool;
use App\Mcp\Tools\AddProspectTool;
use App\Mcp\Tools\AddUploadTool;
use App\Mcp\Tools\AttachReceiptTool;
use App\Mcp\Tools\BillHoursTool;
use App\Mcp\Tools\ConvertProspectTool;
use App\Mcp\Tools\CreateExpenseTool;
use App\Mcp\Tools\CreateIncomeTool;
use App\Mcp\Tools\CreateInvoiceTool;
use App\Mcp\Tools\CreateJournalEntryTool;
use App\Mcp\Tools\CreatePageTool;
use App\Mcp\Tools\CreateReminderTool;
use App\Mcp\Tools\CreateSpaceTool;
use App\Mcp\Tools\CreateTaskTool;
use App\Mcp\Tools\CreditInvoiceTool;
use App\Mcp\Tools\DeleteCalendarFeedTool;
use App\Mcp\Tools\DeleteHoursTool;
use App\Mcp\Tools\DeleteInvoiceTool;
use App\Mcp\Tools\DeletePageTool;
use App\Mcp\Tools\DeleteProspectMessageTool;
use App\Mcp\Tools\DeleteProspectTool;
use App\Mcp\Tools\DeleteReminderTool;
use App\Mcp\Tools\DeleteTaskTool;
use App\Mcp\Tools\DeleteUploadTool;
use App\Mcp\Tools\DraftProspectOutreachTool;
use App\Mcp\Tools\GetCompanyTool;
use App\Mcp\Tools\GetEntryTool;
use App\Mcp\Tools\GetHoursSummaryTool;
use App\Mcp\Tools\GetInvoiceTool;
use App\Mcp\Tools\GetPageTool;
use App\Mcp\Tools\GetProspectTool;
use App\Mcp\Tools\GetReminderTool;
use App\Mcp\Tools\GetSearchConsoleTool;
use App\Mcp\Tools\GetTaskTool;
use App\Mcp\Tools\GetUploadTool;
use App\Mcp\Tools\GetVatReturnTool;
use App\Mcp\Tools\GetYearReportTool;
use App\Mcp\Tools\HoursPdfTool;
use App\Mcp\Tools\InvoicePdfTool;
use App\Mcp\Tools\IssueInvoiceTool;
use App\Mcp\Tools\ListAccountsTool;
use App\Mcp\Tools\ListCalendarFeedsTool;
use App\Mcp\Tools\ListClientsTool;
use App\Mcp\Tools\ListEntriesTool;
use App\Mcp\Tools\ListHoursTool;
use App\Mcp\Tools\ListInvoicesTool;
use App\Mcp\Tools\ListPagesTool;
use App\Mcp\Tools\ListProspectMessagesTool;
use App\Mcp\Tools\ListProspectsTool;
use App\Mcp\Tools\ListRemindersTool;
use App\Mcp\Tools\ListSocialPostsTool;
use App\Mcp\Tools\ListSpacesTool;
use App\Mcp\Tools\ListTasksTool;
use App\Mcp\Tools\ListUploadsTool;
use App\Mcp\Tools\LogHoursTool;
use App\Mcp\Tools\LogProspectMessageTool;
use App\Mcp\Tools\MarkHoursBilledTool;
use App\Mcp\Tools\QueueSocialPostTool;
use App\Mcp\Tools\RenameAccountTool;
use App\Mcp\Tools\ReportPdfTool;
use App\Mcp\Tools\ReverseEntryTool;
use App\Mcp\Tools\SearchProspectsTool;
use App\Mcp\Tools\SettleEntryTool;
use App\Mcp\Tools\UpdateClientTool;
use App\Mcp\Tools\UpdateCompanyTool;
use App\Mcp\Tools\UpdateEntryTool;
use App\Mcp\Tools\UpdateHoursTool;
use App\Mcp\Tools\UpdateInvoiceTool;
use App\Mcp\Tools\UpdatePageTool;
use App\Mcp\Tools\UpdateProspectMessageTool;
use App\Mcp\Tools\UpdateProspectProfileTool;
use App\Mcp\Tools\UpdateProspectTool;
use App\Mcp\Tools\UpdateReminderTool;
use App\Mcp\Tools\UpdateSocialPostTool;
use App\Mcp\Tools\UpdateSpaceTool;
use App\Mcp\Tools\UpdateTaskTool;
use App\Mcp\Tools\UpdateUploadTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('Lore')]
#[Version('1.0.0')]
#[Instructions(<<<'TEXT'
Reads and writes the user's Lore workspace: wiki pages, the Kanban board, reminders, bookkeeping, hour registration, uploaded files and the user's business details.

Pages live in spaces (use list-spaces-tool to find a space slug) and hold Markdown; [[Title]] links to another page. Every body change is kept as a revision. Spaces and pages are shared with every Lore user unless marked private; a private space hides all its pages.

The Kanban board is the task list: columns are todo, in_progress and done. Only the 10 most recent done tasks stay on the board, older ones are archived. Use update-task-tool with status (and optionally position) to move a card.

Reminders have a due time and optionally repeat. Completing a recurring one rolls it forward to its next occurrence; completing a one-off keeps it in the completed list. They can be linked to a page or a task.

Bookkeeping holds the user's double-entry books for a Dutch sole proprietorship. Before booking anything, confirm the date, amount and BTW treatment with the user: editing (update-entry-tool) and deleting (reverse-entry-tool) keep the old version in the records. Filing returns is done by the user, who marks a period filed in the web app; a filed quarter takes no new return figures. To attach a receipt, call attach-receipt-tool and send the file to the link it returns. Before adding invoices, list-entries-tool shows what is already booked; pass a request_key when creating, so a retry cannot book twice.

Invoices live under bookkeeping. create-invoice-tool makes a draft; issue-invoice-tool numbers it and books the income, so never book the same sale with create-income-tool too. Issued invoices cannot be changed, only credited. Mark one paid with settle-entry-tool on its entry_id. Lore does not send invoices. Clients in countries without the euro are billed in US dollars unless you pass currency; line prices and the books stay in euros, converted at the European Central Bank rate.

Hour registration records time worked, per client or for the business itself; all of it counts towards the Dutch urencriterium of 1,225 hours a year. Log only hours the user stated, never estimated or invented ones. bill-hours-tool books income and marks hours billed (it makes no invoice; use create-invoice-tool with hours_until for that): confirm amount and BTW treatment first.

Uploads holds finished files, such as presentations made in a session, each with one category and any tags. To add one, call add-upload-tool and send the file to the link it returns; reuse an existing category where one fits.

Social posts are LinkedIn company page posts, one a day, about Crowded Airport, verbeek.ug and Job Scout in turn, each with a text and one infographic that highlights a single feature. Queued posts publish on their own after a Telegram preview the user can veto, so state only facts checked against the project's live site or code: never invent numbers, customers or quotes. Subjects for verbeek.ug are its solutions pages (mobile money payments, records software, WhatsApp and SMS, process monitoring and the digital business card: a QR code on a printed card that opens a page where people save the contact, book a call or send a message, at verbeek.ug/solutions/digital-business-card), so take the facts from the live page. Call list-social-posts-tool first and pick a subject and angle not used recently. Open with a concrete statement; never write "tired of", "sick of" or "fed up with".

Prospects are potential clients for verbeek.ug, kept apart from clients until they say yes. Describe the ideal client with update-prospect-profile-tool, then search-prospects-tool researches companies on the web in the background (it costs API credits, so call list-prospects-tool first and search only with a reason). Record only public, true facts: never invent a company, contact or email address. Lore never contacts anyone: outreach drafts are for the user to send, and status contacted means the user sent it. Track the conversation with log-prospect-message-tool (each message, whether sent or received, and the channel it went through: email, LinkedIn, WhatsApp...); get-prospect-tool and list-prospect-messages-tool show it. Log only messages the user sent or received, never invented ones. Use convert-prospect-tool when one agrees to work together, after asking for the hourly rate.

Calendar feeds are ICS addresses (Meetup groups, Luma calendars, ...) shown in the dashboard agenda. Call list-calendar-feeds-tool before add-calendar-feed-tool to avoid duplicates, and check the answer's loaded flag.

get-search-console-tool reads how the monitored sites do in Google Search (clicks, impressions, position, top queries, indexing); it is read-only.

get-company-tool gives the user's own business name, KVK number, BTW-id, address and bank details; use it instead of asking or guessing. Suppliers and clients get the BTW-id, never the OB number.

Deleting is permanent. Look a record up first and confirm with the user before deleting.
TEXT)]
class LoreServer extends Server
{
    /** Every tool on one page: not every client follows the cursor to the next. */
    public int $defaultPaginationLength = 100;

    public int $maxPaginationLength = 100;

    protected array $tools = [
        ListSpacesTool::class,
        CreateSpaceTool::class,
        UpdateSpaceTool::class,
        ListPagesTool::class,
        GetPageTool::class,
        CreatePageTool::class,
        UpdatePageTool::class,
        DeletePageTool::class,
        ListTasksTool::class,
        GetTaskTool::class,
        CreateTaskTool::class,
        UpdateTaskTool::class,
        DeleteTaskTool::class,
        ListRemindersTool::class,
        GetReminderTool::class,
        CreateReminderTool::class,
        UpdateReminderTool::class,
        DeleteReminderTool::class,
        ListCalendarFeedsTool::class,
        AddCalendarFeedTool::class,
        DeleteCalendarFeedTool::class,
        ListAccountsTool::class,
        ListEntriesTool::class,
        GetEntryTool::class,
        CreateIncomeTool::class,
        CreateExpenseTool::class,
        CreateJournalEntryTool::class,
        ReverseEntryTool::class,
        SettleEntryTool::class,
        AttachReceiptTool::class,
        AddAccountTool::class,
        RenameAccountTool::class,
        ReportPdfTool::class,
        UpdateEntryTool::class,
        GetVatReturnTool::class,
        GetYearReportTool::class,
        ListClientsTool::class,
        AddClientTool::class,
        UpdateClientTool::class,
        LogHoursTool::class,
        ListHoursTool::class,
        UpdateHoursTool::class,
        DeleteHoursTool::class,
        GetHoursSummaryTool::class,
        BillHoursTool::class,
        MarkHoursBilledTool::class,
        HoursPdfTool::class,
        ListUploadsTool::class,
        GetUploadTool::class,
        AddUploadTool::class,
        UpdateUploadTool::class,
        DeleteUploadTool::class,
        ListSocialPostsTool::class,
        ListProspectsTool::class,
        GetProspectTool::class,
        AddProspectTool::class,
        UpdateProspectTool::class,
        SearchProspectsTool::class,
        DraftProspectOutreachTool::class,
        ConvertProspectTool::class,
        ListProspectMessagesTool::class,
        LogProspectMessageTool::class,
        UpdateProspectMessageTool::class,
        DeleteProspectMessageTool::class,
        DeleteProspectTool::class,
        UpdateProspectProfileTool::class,
        QueueSocialPostTool::class,
        UpdateSocialPostTool::class,
        GetCompanyTool::class,
        UpdateCompanyTool::class,
        GetSearchConsoleTool::class,
        ListInvoicesTool::class,
        GetInvoiceTool::class,
        CreateInvoiceTool::class,
        UpdateInvoiceTool::class,
        DeleteInvoiceTool::class,
        IssueInvoiceTool::class,
        CreditInvoiceTool::class,
        InvoicePdfTool::class,
    ];
}
