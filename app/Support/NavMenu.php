<?php

namespace App\Support;

use App\Models\NavVisit;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

class NavMenu
{
    /**
     * Menu items below Home, in their default order (also the tie-breaker). Items sharing a group are shown together
     * in a submenu, placed where the most used of them would be.
     *
     * @var array<string, array{label: string, route: string, pattern: string, group?: string}>
     */
    public const ITEMS = [
        'tasks' => ['label' => 'Kanban', 'route' => 'tasks.index', 'pattern' => 'tasks.*'],
        'reminders' => ['label' => 'Reminders', 'route' => 'reminders.index', 'pattern' => 'reminders.*'],
        'library' => ['label' => 'Assets', 'route' => 'library.index', 'pattern' => 'library.*'],
        'tags' => ['label' => 'Tags', 'route' => 'tags.index', 'pattern' => 'tags.*'],
        'pointy' => ['label' => 'Pointy', 'route' => 'pointy.index', 'pattern' => 'pointy.*'],
        'deploy' => ['label' => 'Deploy', 'route' => 'deploy.index', 'pattern' => 'deploy.*'],
        'analytics' => ['label' => 'Analytics', 'route' => 'analytics.index', 'pattern' => 'analytics.*'],
        'monitors' => ['label' => 'Server health', 'route' => 'monitors.index', 'pattern' => 'monitors.*'],
        'incidents' => ['label' => 'Incidents', 'route' => 'incidents.index', 'pattern' => 'incidents.*'],
        'vault' => ['label' => 'Vault', 'route' => 'vault.index', 'pattern' => 'vault.*'],
        'company' => ['label' => 'Company', 'route' => 'company.show', 'pattern' => 'company.*'],
        'bookkeeping' => ['label' => 'Bookkeeping', 'route' => 'bookkeeping.index', 'pattern' => 'bookkeeping.*', 'group' => 'Finance'],
        'taxes' => ['label' => 'Taxes', 'route' => 'taxes.index', 'pattern' => 'taxes.*', 'group' => 'Finance'],
        'hours' => ['label' => 'Hours', 'route' => 'hours.index', 'pattern' => 'hours.*', 'group' => 'Finance'],
        'clients' => ['label' => 'Clients', 'route' => 'clients.index', 'pattern' => 'clients.*', 'group' => 'Clients & prospects'],
        'prospects' => ['label' => 'Prospects', 'route' => 'prospects.index', 'pattern' => 'prospects.*', 'group' => 'Clients & prospects'],
        'contacts' => ['label' => 'Contacts', 'route' => 'contacts.index', 'pattern' => 'contacts.*', 'group' => 'Clients & prospects'],
        'flowline' => ['label' => 'Flowline', 'route' => 'flowline.index', 'pattern' => 'flowline.*'],
        'social' => ['label' => 'Social posts', 'route' => 'social.index', 'pattern' => 'social.*'],
    ];

    /** @var list<string> menu items only admins see */
    public const ADMIN_ITEMS = ['company', 'bookkeeping', 'taxes', 'hours', 'clients', 'social', 'prospects', 'contacts', 'flowline'];

    /**
     * The menu items each role below admin sees. A role missing here (the plain user) sees every item except the admin-only ones.
     * The admin role always shows everything. This only shapes the menu; it does not lock the pages themselves.
     *
     * @var array<string, list<string>>
     */
    public const ROLE_ITEMS = [
        User::ROLE_DEVELOPER => ['tasks', 'reminders', 'library', 'tags', 'deploy', 'analytics', 'monitors', 'incidents', 'vault'],
        User::ROLE_MEMBER => ['tasks', 'reminders', 'library', 'tags', 'pointy'],
    ];

    /**
     * Background endpoints that poll and must not count as a visit.
     *
     * @var list<string>
     */
    public const POLLING_ROUTES = ['deploy.state', 'deploy.active', 'analytics.live'];

    /**
     * The key of the menu item the given route name belongs to, if any.
     */
    public static function itemFor(?string $routeName): ?string
    {
        foreach (self::ITEMS as $key => $item) {
            if ($routeName !== null && ! in_array($routeName, self::POLLING_ROUTES, true) && fnmatch($item['pattern'], $routeName)) {
                return $key;
            }
        }

        return null;
    }

    /**
     * Menu items ordered by the signed-in user's most visited first; ties keep the default order.
     *
     * @return array<string, array{label: string, route: string, pattern: string, group?: string}>
     */
    public static function sorted(): array
    {
        $visits = Auth::id() === null ? collect() : NavVisit::where('user_id', Auth::id())->pluck('visits', 'item');
        $keys = array_keys(self::ITEMS);
        usort($keys, fn (string $a, string $b) => ($visits[$b] ?? 0) <=> ($visits[$a] ?? 0));

        $items = array_replace(array_flip($keys), self::ITEMS);

        return array_intersect_key($items, array_flip(self::keysFor(Auth::user())));
    }

    /**
     * The keys of the menu items the user's active role shows, among those of the modules their workspace has.
     *
     * @return list<string>
     */
    public static function keysFor(?User $user): array
    {
        $all = array_keys(self::ITEMS);

        if ($user === null) {
            return [];
        }

        $role = $user->activeRole();

        $forRole = match (true) {
            $role === User::ROLE_ADMIN => $all,
            isset(self::ROLE_ITEMS[$role]) => array_values(array_intersect($all, self::ROLE_ITEMS[$role])),
            $user->hasRestrictedAccess() => $all,
            default => array_values(array_diff($all, self::ADMIN_ITEMS)),
        };

        return array_values(array_intersect($forRole, Modules::navItemsFor($user->workspace)));
    }
}
