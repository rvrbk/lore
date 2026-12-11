<?php

namespace App\Http\Controllers;

use App\Models\BookingType;
use App\Models\CalendarSource;
use App\Models\Monitor;
use App\Models\Page;
use App\Models\Reminder;
use App\Models\WorldClock;
use App\Services\CalendarAgenda;
use App\Services\CommitLog;
use App\Services\GoogleAnalytics;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user();

        return view('dashboard', [
            'clocks' => WorldClock::orderBy('position')->orderBy('id')->get(),
            'cities' => WorldClock::cities(),
            'commits' => $user->hasModule('deploy') ? app(CommitLog::class)->latest() : [],
            'analytics' => $user->hasModule('analytics') ? app(GoogleAnalytics::class)->summary() : null,
            'showMonitors' => $user->hasModule('monitors'),
            'monitors' => $monitors = $user->hasModule('monitors') ? Monitor::orderBy('name')->get() : new Collection,
            'sparks' => Monitor::sparklines($monitors),
            'due' => Reminder::due()->with('page')->orderBy('due_at')->get(),
            'bookingTypes' => $user->hasModule('scheduling') ? BookingType::where('is_active', true)->orderBy('name')->get(['id', 'slug', 'name']) : new Collection,
            'agenda' => app(CalendarAgenda::class)->days(),
            'overview' => app(CalendarAgenda::class)->overview(),
            'agendaColors' => app(CalendarAgenda::class)->colors(),
            'calendarSources' => CalendarSource::orderBy('name')->get(),
            'recent' => Page::with('space')->latest('updated_at')->limit(8)->get(),
        ]);
    }
}
