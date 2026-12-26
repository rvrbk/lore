<?php

namespace App\Support;

use App\Mcp\Tools\AddAccountTool;
use App\Mcp\Tools\AddCalendarFeedTool;
use App\Mcp\Tools\AddClientTool;
use App\Mcp\Tools\AddContactTool;
use App\Mcp\Tools\AddProspectTool;
use App\Mcp\Tools\AddSiteTool;
use App\Mcp\Tools\AddTaxDocumentTool;
use App\Mcp\Tools\AddUploadTool;
use App\Mcp\Tools\AttachReceiptTool;
use App\Mcp\Tools\BillHoursTool;
use App\Mcp\Tools\ConvertContactTool;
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
use App\Mcp\Tools\GetContactTool;
use App\Mcp\Tools\GetEntryTool;
use App\Mcp\Tools\GetHoursSummaryTool;
use App\Mcp\Tools\GetInvoiceTool;
use App\Mcp\Tools\GetPageTool;
use App\Mcp\Tools\GetProspectTool;
use App\Mcp\Tools\GetReminderTool;
use App\Mcp\Tools\GetSearchConsoleTool;
use App\Mcp\Tools\GetSocialPostTool;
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
use App\Mcp\Tools\ListContactsTool;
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
use App\Mcp\Tools\ListTaxDocumentsTool;
use App\Mcp\Tools\ListUploadsTool;
use App\Mcp\Tools\LogContactInteractionTool;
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
use App\Mcp\Tools\UpdateContactTool;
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
use App\Models\Workspace;
use Illuminate\Support\Collection;

/**
 * Everything a workspace can have switched on: which menu items, MCP tools and instructions belong to which module.
 *
 * A module is core (every workspace has it), optional (an admin switches it on per workspace) or internal (only the
 * operator's own workspace can have it, never a customer's). Adding a feature for customers means adding a module here.
 */
class Modules
{
    public const CORE = 'core';

    public const TIER_CORE = 'core';

    public const TIER_OPTIONAL = 'optional';

    public const TIER_INTERNAL = 'internal';

    /**
     * @var array<string, array{label: string, tier: string, nav: list<string>, tools: list<class-string>}>
     */
    public const MODULES = [
        'core' => [
            'label' => 'Core: pages, board, reminders, assets',
            'tier' => self::TIER_CORE,
            'nav' => ['tasks', 'reminders', 'library', 'tags'],
            'tools' => [
                ListSpacesTool::class, CreateSpaceTool::class, UpdateSpaceTool::class,
                ListPagesTool::class, GetPageTool::class, CreatePageTool::class, UpdatePageTool::class, DeletePageTool::class,
                ListTasksTool::class, GetTaskTool::class, CreateTaskTool::class, UpdateTaskTool::class, DeleteTaskTool::class,
                ListRemindersTool::class, GetReminderTool::class, CreateReminderTool::class, UpdateReminderTool::class, DeleteReminderTool::class,
                ListCalendarFeedsTool::class, AddCalendarFeedTool::class, DeleteCalendarFeedTool::class,
                ListUploadsTool::class, GetUploadTool::class, AddUploadTool::class, UpdateUploadTool::class, DeleteUploadTool::class,
            ],
        ],
        'company' => [
            'label' => 'Company details',
            'tier' => self::TIER_OPTIONAL,
            'nav' => ['company'],
            'tools' => [GetCompanyTool::class, UpdateCompanyTool::class],
        ],
        'clients' => [
            'label' => 'Clients',
            'tier' => self::TIER_OPTIONAL,
            'nav' => ['clients'],
            'tools' => [ListClientsTool::class, AddClientTool::class, UpdateClientTool::class],
        ],
        'hours' => [
            'label' => 'Hour registration',
            'tier' => self::TIER_OPTIONAL,
            'nav' => ['hours'],
            'tools' => [
                LogHoursTool::class, ListHoursTool::class, UpdateHoursTool::class, DeleteHoursTool::class,
                GetHoursSummaryTool::class, BillHoursTool::class, MarkHoursBilledTool::class, HoursPdfTool::class,
            ],
        ],
        'bookkeeping' => [
            'label' => 'Bookkeeping and invoices (Dutch)',
            'tier' => self::TIER_OPTIONAL,
            'nav' => ['bookkeeping', 'taxes'],
            'tools' => [
                ListAccountsTool::class, ListEntriesTool::class, GetEntryTool::class, CreateIncomeTool::class, CreateExpenseTool::class,
                CreateJournalEntryTool::class, ReverseEntryTool::class, SettleEntryTool::class, AttachReceiptTool::class,
                AddAccountTool::class, RenameAccountTool::class, ReportPdfTool::class, UpdateEntryTool::class,
                GetVatReturnTool::class, GetYearReportTool::class, AddTaxDocumentTool::class, ListTaxDocumentsTool::class,
                ListInvoicesTool::class, GetInvoiceTool::class, CreateInvoiceTool::class, UpdateInvoiceTool::class,
                DeleteInvoiceTool::class, IssueInvoiceTool::class, CreditInvoiceTool::class, InvoicePdfTool::class,
            ],
        ],
        'scheduling' => [
            'label' => 'Scheduling (booking pages)',
            'tier' => self::TIER_INTERNAL,
            'nav' => ['pointy'],
            'tools' => [],
        ],
        'social' => [
            'label' => 'Social posts',
            'tier' => self::TIER_INTERNAL,
            'nav' => ['social'],
            'tools' => [ListSocialPostsTool::class, GetSocialPostTool::class, QueueSocialPostTool::class, UpdateSocialPostTool::class],
        ],
        'prospects' => [
            'label' => 'Prospects',
            'tier' => self::TIER_INTERNAL,
            'nav' => ['prospects'],
            'tools' => [
                ListProspectsTool::class, GetProspectTool::class, AddProspectTool::class, UpdateProspectTool::class,
                SearchProspectsTool::class, DraftProspectOutreachTool::class, ConvertProspectTool::class,
                ListProspectMessagesTool::class, LogProspectMessageTool::class, UpdateProspectMessageTool::class,
                DeleteProspectMessageTool::class, DeleteProspectTool::class, UpdateProspectProfileTool::class,
            ],
        ],
        'contacts' => [
            'label' => 'Contacts (business network)',
            'tier' => self::TIER_INTERNAL,
            'nav' => ['contacts'],
            'tools' => [
                ListContactsTool::class, GetContactTool::class, AddContactTool::class, UpdateContactTool::class,
                LogContactInteractionTool::class, ConvertContactTool::class,
            ],
        ],
        'flowline' => ['label' => 'Flowline admin links', 'tier' => self::TIER_INTERNAL, 'nav' => ['flowline'], 'tools' => []],
        'deploy' => ['label' => 'Deploys', 'tier' => self::TIER_INTERNAL, 'nav' => ['deploy'], 'tools' => []],
        'analytics' => ['label' => 'Analytics and Search Console', 'tier' => self::TIER_INTERNAL, 'nav' => ['analytics'], 'tools' => [GetSearchConsoleTool::class, AddSiteTool::class]],
        'monitors' => ['label' => 'Server health', 'tier' => self::TIER_INTERNAL, 'nav' => ['monitors'], 'tools' => []],
        'incidents' => ['label' => 'Incidents', 'tier' => self::TIER_INTERNAL, 'nav' => ['incidents'], 'tools' => []],
        'vault' => ['label' => 'Password vault', 'tier' => self::TIER_INTERNAL, 'nav' => ['vault'], 'tools' => []],
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::MODULES);
    }

    /**
     * The modules an admin may switch on or off for a customer's workspace.
     *
     * @return list<string>
     */
    public static function optionalKeys(): array
    {
        return array_keys(array_filter(self::MODULES, fn (array $module) => $module['tier'] === self::TIER_OPTIONAL));
    }

    /**
     * What a new customer workspace starts with: the core alone.
     *
     * @return list<string>
     */
    public static function defaults(): array
    {
        return [self::CORE];
    }

    /** The module a menu item belongs to. */
    public static function forNavItem(string $item): ?string
    {
        foreach (self::MODULES as $key => $module) {
            if (in_array($item, $module['nav'], true)) {
                return $key;
            }
        }

        return null;
    }

    /**
     * The menu items of the modules the workspace has.
     *
     * @return list<string>
     */
    public static function navItemsFor(?Workspace $workspace): array
    {
        return self::enabledModules($workspace)->flatMap(fn (string $key) => self::MODULES[$key]['nav'])->values()->all();
    }

    /**
     * The MCP tools of the modules the workspace has.
     *
     * @return list<class-string>
     */
    public static function toolsFor(?Workspace $workspace): array
    {
        return self::enabledModules($workspace)->flatMap(fn (string $key) => self::MODULES[$key]['tools'])->values()->all();
    }

    /** What an assistant is told about the tools it has: one paragraph group per module the workspace has. */
    public static function instructionsFor(?Workspace $workspace): string
    {
        $parts = ["Reads and writes the user's Lore workspace."];
        foreach (self::enabledModules($workspace) as $key) {
            $file = resource_path("data/mcp-instructions/{$key}.md");
            if (is_file($file)) {
                $parts[] = trim((string) file_get_contents($file));
            }
        }

        return implode("\n\n", $parts);
    }

    /** @return Collection<int, string> */
    private static function enabledModules(?Workspace $workspace): Collection
    {
        return collect(self::keys())->filter(fn (string $key) => $workspace?->hasModule($key) ?? $key === self::CORE)->values();
    }
}
