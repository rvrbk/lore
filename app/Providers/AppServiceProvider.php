<?php

namespace App\Providers;

use App\Models\Booking;
use App\Models\Deployment;
use App\Models\Incident;
use App\Models\Monitor;
use App\Models\Page;
use App\Models\Reminder;
use App\Models\Space;
use App\Models\WorldClock;
use App\Services\CommitStreak;
use App\Services\Prospects\ClaudeProspectAi;
use App\Services\Prospects\ProspectAi;
use App\Services\Vault\VaultSealer;
use App\Support\NavMenu;
use Carbon\CarbonInterval;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\DevCommands;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Passport;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(VaultSealer::class, fn () => VaultSealer::fromConfig());
        $this->app->bind(ProspectAi::class, ClaudeProspectAi::class);

        // routes/web.php declares the few OAuth routes Lore uses.
        Passport::ignoreRoutes();
        Passport::$deviceCodeGrantEnabled = false;
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Stack traces in logs and error pages must never carry the arguments of the calls (they could be a password).
        ini_set('zend.exception_ignore_args', '1');

        Passport::authorizationView('auth.authorize');
        // Short access tokens; the refresh token keeps an app that is in use connected.
        Passport::tokensExpireIn(CarbonInterval::day());
        Passport::refreshTokensExpireIn(CarbonInterval::days(90));

        // Runs the scheduler (reminder notifications) alongside `composer dev` / `php artisan dev`.
        DevCommands::artisan('schedule:work', 'scheduler');

        View::composer('components.layouts.app', fn ($view) => $view->with([
            'navItems' => NavMenu::sorted(),
            'commitStreak' => Auth::user()?->hasModule('deploy') ? app(CommitStreak::class)->current() : ['days' => 0, 'committed_today' => false, 'at_risk' => false, 'best' => 0],
            'navSpaces' => Space::orderBy('name')->get(),
            'headerClock' => WorldClock::where('is_header', true)->first(),
            'nextBooking' => Booking::active()->with('type')->where('ends_at', '>', now())->orderBy('starts_at')->first(),
            'activeDeployments' => Auth::user()?->hasModule('deploy') ? Deployment::active()->orderBy('id')->get(['site', 'status']) : new Collection,
            'dueCount' => Reminder::due()->count(),
            'openIncidents' => Auth::user()?->hasModule('incidents') ? Incident::open()->orderBy('started_at')->get() : new Collection,
            'downCount' => Auth::user()?->hasModule('monitors') ? Monitor::where('is_up', false)->count() : 0,
            'pinnedPages' => Page::whereNotNull('pinned_at')->orderBy('pinned_at')->limit(10)->get(),
            'recentPages' => Page::whereNotNull('viewed_at')->orderByDesc('viewed_at')->limit(5)->get(),
        ]));
    }
}
