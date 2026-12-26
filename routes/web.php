<?php

use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BookkeepingEntryController;
use App\Http\Controllers\BookkeepingReportController;
use App\Http\Controllers\CalendarSourceController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\ConfirmPasswordController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeployController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\FlowlineController;
use App\Http\Controllers\HoursController;
use App\Http\Controllers\IncidentController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\LedgerAccountController;
use App\Http\Controllers\LibraryController;
use App\Http\Controllers\MarkdownController;
use App\Http\Controllers\McpSettingsController;
use App\Http\Controllers\MonitorController;
use App\Http\Controllers\MonitorSubscriptionController;
use App\Http\Controllers\NewsController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PendingUserController;
use App\Http\Controllers\PointyBookingController;
use App\Http\Controllers\PointyController;
use App\Http\Controllers\PointyGoogleController;
use App\Http\Controllers\ProspectController;
use App\Http\Controllers\ReminderController;
use App\Http\Controllers\RoleSwitchController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SharedUploadController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SocialController;
use App\Http\Controllers\SpaceController;
use App\Http\Controllers\StatusPageController;
use App\Http\Controllers\TagController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TaxDocumentController;
use App\Http\Controllers\TelegramSettingsController;
use App\Http\Controllers\TwoFactorChallengeController;
use App\Http\Controllers\TwoFactorSettingsController;
use App\Http\Controllers\UploadController;
use App\Http\Controllers\VaultController;
use App\Http\Controllers\VaultExportController;
use App\Http\Controllers\VaultExtensionController;
use App\Http\Controllers\VaultKeySettingsController;
use App\Http\Controllers\WeatherController;
use App\Http\Controllers\WorkspaceController;
use App\Http\Controllers\WorldClockController;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureModuleEnabled;
use App\Http\Middleware\EnsureRestrictedAccess;
use App\Http\Middleware\ScopeToCurrentUser;
use App\Http\Middleware\ShowLandingToGuests;
use Illuminate\Support\Facades\Route;
use Laravel\Passport\Http\Controllers\AccessTokenController;
use Laravel\Passport\Http\Controllers\ApproveAuthorizationController;
use Laravel\Passport\Http\Controllers\AuthorizationController;
use Laravel\Passport\Http\Controllers\DenyAuthorizationController;

Route::middleware('guest')->group(function () {
    Route::get('login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:5,1');
    Route::get('register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:5,1');
    Route::get('forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:5,1')->name('password.email');
    Route::get('reset-password/{token}', [PasswordResetController::class, 'form'])->name('password.reset');
    Route::post('reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:5,1')->name('password.update');
});

Route::get('sitemap.xml', SitemapController::class)->name('sitemap');
Route::view('privacy', 'privacy')->name('privacy');
Route::get('pointy/booking/{token}', [PointyBookingController::class, 'booking'])->name('pointy.booking');
Route::post('pointy/booking/{token}/cancel', [PointyBookingController::class, 'cancel'])->middleware('throttle:10,1')->name('pointy.cancel');
Route::get('pointy/{slug}', [PointyBookingController::class, 'show'])->name('pointy.show');
Route::post('pointy/{slug}', [PointyBookingController::class, 'book'])->middleware('throttle:10,1')->name('pointy.book');

Route::get('two-factor-challenge', [TwoFactorChallengeController::class, 'show'])->name('two-factor.challenge');
Route::post('two-factor-challenge', [TwoFactorChallengeController::class, 'verify'])->middleware('throttle:5,1,two-factor-challenge')->name('two-factor.verify');

Route::get('status/{token}', StatusPageController::class)->name('status.show');
Route::get('shared/{token}', [SharedUploadController::class, 'show'])->middleware('throttle:60,1,shared-upload')->name('shared.show');
Route::get('shared/{token}/download', [SharedUploadController::class, 'download'])->middleware('throttle:60,1,shared-upload')->name('shared.download');

// Passport's routes are declared here instead of by the package, so that letting an app in asks for the password again.
Route::post('oauth/token', [AccessTokenController::class, 'issueToken'])->withoutMiddleware('web')->middleware('throttle:60,1,oauth-token')->name('passport.token');
Route::middleware(['auth', 'password.confirm'])->group(function () {
    Route::get('oauth/authorize', [AuthorizationController::class, 'authorize'])->name('passport.authorizations.authorize');
    Route::post('oauth/authorize', [ApproveAuthorizationController::class, 'approve'])->name('passport.authorizations.approve');
    Route::delete('oauth/authorize', [DenyAuthorizationController::class, 'deny'])->name('passport.authorizations.deny');
});

Route::middleware([ShowLandingToGuests::class, 'auth', ScopeToCurrentUser::class, EnsureModuleEnabled::class])->group(function () {
    Route::post('logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/', DashboardController::class)->name('dashboard');
    Route::get('weather', WeatherController::class)->name('weather');
    Route::get('confirm-password', [ConfirmPasswordController::class, 'show'])->name('password.confirm');
    Route::post('confirm-password', [ConfirmPasswordController::class, 'confirm'])->middleware('throttle:6,1,password-confirm');
    Route::get('settings/two-factor', [TwoFactorSettingsController::class, 'show'])->name('settings.two-factor');
    Route::get('extension', [VaultExtensionController::class, 'show'])->name('extension.show');
    Route::get('extension/download', [VaultExtensionController::class, 'download'])->name('extension.download');
    Route::get('settings/vault-key', [VaultKeySettingsController::class, 'show'])->name('settings.vault-key');
    Route::get('settings/mcp', [McpSettingsController::class, 'show'])->name('settings.mcp');
    Route::middleware('password.confirm')->group(function () {
        Route::post('settings/mcp', [McpSettingsController::class, 'store'])->name('settings.mcp.store');
        Route::delete('settings/mcp/{token}', [McpSettingsController::class, 'destroy'])->name('settings.mcp.destroy');
        Route::delete('settings/mcp/apps/{client}', [McpSettingsController::class, 'disconnect'])->whereUuid('client')->name('settings.mcp.disconnect');
        Route::put('settings/vault-key', [VaultKeySettingsController::class, 'update'])->name('settings.vault-key.update');
        Route::delete('settings/vault-key', [VaultKeySettingsController::class, 'destroy'])->name('settings.vault-key.destroy');
        Route::post('settings/two-factor', [TwoFactorSettingsController::class, 'start'])->name('settings.two-factor.start');
        Route::post('settings/two-factor/recovery-codes', [TwoFactorSettingsController::class, 'regenerateRecoveryCodes'])->name('settings.two-factor.recovery-codes');
        Route::delete('settings/two-factor', [TwoFactorSettingsController::class, 'disable'])->name('settings.two-factor.disable');
    });
    Route::post('settings/two-factor/confirm', [TwoFactorSettingsController::class, 'confirm'])->middleware('throttle:5,1,two-factor-setup')->name('settings.two-factor.confirm');

    // The password vault: two-factor, a recent password confirmation (which lapses after idle time) and rate limits on every route.
    Route::middleware(['vault.no-recording', 'two-factor', 'vault.idle', 'password.confirm', 'throttle:60,1,vault'])->prefix('vault')->name('vault.')->group(function () {
        Route::get('export', [VaultExportController::class, 'show'])->name('export');
        Route::get('export/decrypt-tool', [VaultExportController::class, 'decryptTool'])->name('export.decrypt-tool');
        Route::post('export', [VaultExportController::class, 'download'])->middleware('throttle:10,1,vault-export-attempts')->name('export.download');
        Route::get('/', [VaultController::class, 'index'])->name('index');
        Route::get('items', [VaultController::class, 'items'])->name('items');
        Route::post('/', [VaultController::class, 'store'])->name('store');
        Route::get('{item}/edit', [VaultController::class, 'edit'])->name('edit');
        Route::put('{item}', [VaultController::class, 'update'])->name('update');
        Route::delete('{item}', [VaultController::class, 'destroy'])->name('destroy');
        Route::post('{item}/reveal', [VaultController::class, 'reveal'])->middleware('throttle:30,1,vault-reveal')->name('reveal');
    });
    Route::prefix('prospects')->name('prospects.')->middleware(EnsureAdmin::class)->group(function () {
        Route::get('/', [ProspectController::class, 'index'])->name('index');
        Route::post('/', [ProspectController::class, 'store'])->name('store');
        Route::put('profile', [ProspectController::class, 'profile'])->name('profile');
        Route::post('search', [ProspectController::class, 'search'])->name('search');
        Route::post('presets', [ProspectController::class, 'storePreset'])->name('presets.store');
        Route::post('presets/generate', [ProspectController::class, 'generatePresets'])->name('presets.generate');
        Route::delete('presets/{preset}', [ProspectController::class, 'destroyPreset'])->whereNumber('preset')->name('presets.destroy');
        Route::get('searches', [ProspectController::class, 'searches'])->name('searches');
        Route::get('{prospect}', [ProspectController::class, 'show'])->whereNumber('prospect')->name('show');
        Route::put('{prospect}', [ProspectController::class, 'update'])->whereNumber('prospect')->name('update');
        Route::post('{prospect}/move', [ProspectController::class, 'move'])->whereNumber('prospect')->name('move');
        Route::post('{prospect}/messages', [ProspectController::class, 'storeMessage'])->whereNumber('prospect')->name('messages.store');
        Route::put('{prospect}/messages/{message}', [ProspectController::class, 'updateMessage'])->whereNumber(['prospect', 'message'])->name('messages.update');
        Route::delete('{prospect}/messages/{message}', [ProspectController::class, 'destroyMessage'])->whereNumber(['prospect', 'message'])->name('messages.destroy');
        Route::post('{prospect}/draft', [ProspectController::class, 'draft'])->whereNumber('prospect')->name('draft');
        Route::post('{prospect}/convert', [ProspectController::class, 'convert'])->whereNumber('prospect')->name('convert');
        Route::delete('{prospect}', [ProspectController::class, 'destroy'])->whereNumber('prospect')->name('destroy');
    });
    Route::prefix('social')->name('social.')->middleware(EnsureAdmin::class)->group(function () {
        Route::get('/', [SocialController::class, 'index'])->name('index');
        Route::post('linkedin/connect', [SocialController::class, 'connect'])->name('linkedin.connect');
        Route::get('linkedin/callback', [SocialController::class, 'callback'])->name('linkedin.callback');
        Route::delete('linkedin', [SocialController::class, 'disconnect'])->name('linkedin.disconnect');
        Route::get('{post}/image', [SocialController::class, 'image'])->whereNumber('post')->name('image');
        Route::get('{post}/edit', [SocialController::class, 'edit'])->whereNumber('post')->name('edit');
        Route::put('{post}', [SocialController::class, 'update'])->whereNumber('post')->name('update');
        Route::post('{post}/status', [SocialController::class, 'status'])->whereNumber('post')->name('status');
        Route::delete('{post}', [SocialController::class, 'destroy'])->whereNumber('post')->name('destroy');
    });
    Route::get('admin/users', [PendingUserController::class, 'index'])->name('admin.users.index');
    Route::post('admin/users/{user}/approve', [PendingUserController::class, 'approve'])->name('admin.users.approve');
    Route::delete('admin/users/{user}', [PendingUserController::class, 'reject'])->name('admin.users.reject');
    Route::delete('admin/users/{user}/account', [PendingUserController::class, 'destroy'])->name('admin.users.destroy');
    Route::put('admin/users/{user}/role', [PendingUserController::class, 'role'])->name('admin.users.role');
    Route::prefix('flowline')->name('flowline.')->middleware(EnsureAdmin::class)->group(function () {
        Route::get('/', [FlowlineController::class, 'index'])->name('index');
        Route::post('/', [FlowlineController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::post('vsla', [FlowlineController::class, 'storeVslaGroup'])->middleware('throttle:10,1')->name('vsla.store');
    });
    Route::prefix('admin/workspaces')->name('admin.workspaces.')->middleware(EnsureAdmin::class)->group(function () {
        Route::get('/', [WorkspaceController::class, 'index'])->name('index');
        Route::post('/', [WorkspaceController::class, 'store'])->name('store');
        Route::get('{workspace}', [WorkspaceController::class, 'show'])->whereNumber('workspace')->name('show');
        Route::put('{workspace}', [WorkspaceController::class, 'update'])->whereNumber('workspace')->name('update');
        Route::post('{workspace}/invitations', [InvitationController::class, 'store'])->whereNumber('workspace')->name('invitations.store');
        Route::delete('{workspace}', [WorkspaceController::class, 'destroy'])->whereNumber('workspace')->name('destroy');
    });
    Route::delete('admin/invitations/{invitation}', [InvitationController::class, 'destroy'])->whereNumber('invitation')->middleware(EnsureAdmin::class)->name('admin.invitations.destroy');
    Route::put('admin/users/{user}/workspace', [WorkspaceController::class, 'moveMember'])->middleware(EnsureAdmin::class)->name('admin.users.workspace');
    Route::post('role/switch', [RoleSwitchController::class, 'update'])->name('role.switch');
    Route::get('settings', [SettingsController::class, 'show'])->name('settings.index');
    Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
    Route::get('settings/telegram', [TelegramSettingsController::class, 'show'])->name('settings.telegram');
    Route::post('settings/telegram/check', [TelegramSettingsController::class, 'check'])->name('settings.telegram.check');
    Route::put('settings/telegram/digest', [TelegramSettingsController::class, 'digest'])->name('settings.telegram.digest');
    Route::post('settings/telegram/test', [TelegramSettingsController::class, 'test'])->name('settings.telegram.test');
    Route::delete('settings/telegram', [TelegramSettingsController::class, 'disconnect'])->name('settings.telegram.disconnect');
    Route::post('calendar-sources', [CalendarSourceController::class, 'store'])->name('calendar-sources.store');
    Route::put('calendar-colors', [CalendarSourceController::class, 'updateColors'])->name('calendar-colors.update');
    Route::patch('calendar-sources/{calendarSource}', [CalendarSourceController::class, 'update'])->name('calendar-sources.update');
    Route::delete('calendar-sources/{calendarSource}', [CalendarSourceController::class, 'destroy'])->name('calendar-sources.destroy');

    Route::post('world-clocks', [WorldClockController::class, 'store'])->name('world-clocks.store');
    Route::post('world-clocks/reorder', [WorldClockController::class, 'reorder'])->name('world-clocks.reorder');
    Route::patch('world-clocks/{worldClock}/style', [WorldClockController::class, 'toggleStyle'])->name('world-clocks.style');
    Route::patch('world-clocks/{worldClock}/header', [WorldClockController::class, 'toggleHeader'])->name('world-clocks.header');
    Route::delete('world-clocks/{worldClock}', [WorldClockController::class, 'destroy'])->name('world-clocks.destroy');
    Route::get('scheduling', [PointyController::class, 'index'])->name('pointy.index');
    Route::post('pointy/google/connect', [PointyGoogleController::class, 'connect'])->name('pointy.google.connect');
    Route::get('pointy/google/callback', [PointyGoogleController::class, 'callback'])->name('pointy.google.callback');
    Route::delete('pointy/google', [PointyGoogleController::class, 'disconnect'])->name('pointy.google.disconnect');
    Route::post('scheduling/types', [PointyController::class, 'store'])->name('pointy.types.store');
    Route::put('scheduling/types/{bookingType}', [PointyController::class, 'update'])->name('pointy.types.update');
    Route::delete('scheduling/types/{bookingType}', [PointyController::class, 'destroy'])->name('pointy.types.destroy');
    Route::post('scheduling/types/{bookingType}/exceptions', [PointyController::class, 'storeException'])->name('pointy.exceptions.store');
    Route::delete('scheduling/exceptions/{exception}', [PointyController::class, 'destroyException'])->name('pointy.exceptions.destroy');
    Route::post('scheduling/sites', [PointyController::class, 'storeSite'])->name('pointy.sites.store');
    Route::put('scheduling/sites/{site}', [PointyController::class, 'updateSite'])->name('pointy.sites.update');
    Route::delete('scheduling/sites/{site}', [PointyController::class, 'destroySite'])->name('pointy.sites.destroy');
    Route::post('scheduling/requests', [PointyController::class, 'sendRequest'])->name('pointy.requests.send');
    Route::post('scheduling/bookings/{booking}/cancel', [PointyController::class, 'cancel'])->name('pointy.bookings.cancel');
    Route::get('/search', SearchController::class)->name('search');
    Route::get('/search/quick', [SearchController::class, 'quick'])->name('search.quick');
    Route::get('palette', [SearchController::class, 'palette'])->name('palette');
    Route::post('markdown/preview', MarkdownController::class)->name('markdown.preview');
    Route::post('uploads', [UploadController::class, 'store'])->name('uploads.store');
    Route::get('uploads/{filename}', [UploadController::class, 'show'])->name('uploads.show');
    Route::get('library', [LibraryController::class, 'index'])->name('library.index');
    Route::post('library', [LibraryController::class, 'store'])->name('library.store');
    Route::get('library/{upload}', [LibraryController::class, 'download'])->whereNumber('upload')->name('library.download');
    Route::get('library/{upload}/edit', [LibraryController::class, 'edit'])->whereNumber('upload')->name('library.edit');
    Route::post('library/{upload}/share', [LibraryController::class, 'share'])->whereNumber('upload')->name('library.share');
    Route::delete('library/{upload}/share', [LibraryController::class, 'unshare'])->whereNumber('upload')->name('library.unshare');
    Route::put('library/{upload}', [LibraryController::class, 'update'])->whereNumber('upload')->name('library.update');
    Route::delete('library/{upload}', [LibraryController::class, 'destroy'])->whereNumber('upload')->name('library.destroy');
    Route::get('tags', [TagController::class, 'index'])->name('tags.index');
    Route::get('tags/suggestions', [TagController::class, 'suggestions'])->name('tags.suggestions');
    Route::get('tags/{tag}', [TagController::class, 'show'])->name('tags.show');
    Route::get('export', [ExportController::class, 'all'])->name('export.all');
    Route::get('spaces/{space}/export', [ExportController::class, 'space'])->name('export.space');

    Route::resource('spaces', SpaceController::class)->except('index');
    Route::get('spaces/{space}/pages/create', [PageController::class, 'create'])->name('pages.create');
    Route::post('spaces/{space}/pages', [PageController::class, 'store'])->name('pages.store');
    Route::get('pages/{page}', [PageController::class, 'show'])->name('pages.show');
    Route::get('pages/{page}/edit', [PageController::class, 'edit'])->name('pages.edit');
    Route::put('pages/{page}', [PageController::class, 'update'])->name('pages.update');
    Route::delete('pages/{page}', [PageController::class, 'destroy'])->name('pages.destroy');
    Route::post('pages/{page}/pin', [PageController::class, 'pin'])->name('pages.pin');
    Route::get('pages/{page}/pdf', [PageController::class, 'pdf'])->name('pages.pdf');
    Route::get('pages/{page}/history', [PageController::class, 'history'])->name('pages.history');
    Route::post('pages/{page}/history/{revision}/restore', [PageController::class, 'restore'])->name('pages.restore');

    Route::get('board', [TaskController::class, 'index'])->name('tasks.index');
    Route::get('board/archive', [TaskController::class, 'archive'])->name('tasks.archive');
    Route::post('tasks/{task}/restore', [TaskController::class, 'restore'])->name('tasks.restore');
    Route::post('tasks', [TaskController::class, 'store'])->name('tasks.store');
    Route::put('tasks/{task}', [TaskController::class, 'update'])->name('tasks.update');
    Route::delete('tasks/{task}', [TaskController::class, 'destroy'])->name('tasks.destroy');
    Route::post('tasks/{task}/move', [TaskController::class, 'move'])->name('tasks.move');

    Route::post('monitors/{monitor}/subscription', [MonitorSubscriptionController::class, 'store'])->name('monitors.subscribe');
    Route::delete('monitors/{monitor}/subscription', [MonitorSubscriptionController::class, 'destroy'])->name('monitors.unsubscribe');
    Route::get('monitors', [MonitorController::class, 'index'])->name('monitors.index');
    Route::get('monitors/{monitor}', [MonitorController::class, 'show'])->name('monitors.show');
    Route::post('monitors/check', [MonitorController::class, 'check'])->name('monitors.check');
    Route::post('monitors/{monitor}/check', [MonitorController::class, 'check'])->name('monitors.check-one');
    Route::put('monitors/{monitor}', [MonitorController::class, 'update'])->name('monitors.update');
    Route::delete('monitors/{monitor}', [MonitorController::class, 'destroy'])->name('monitors.destroy');

    Route::get('incidents', [IncidentController::class, 'index'])->name('incidents.index');
    Route::get('incidents/{incident}', [IncidentController::class, 'show'])->name('incidents.show');
    Route::put('incidents/{incident}', [IncidentController::class, 'update'])->name('incidents.update');
    Route::post('incidents/{incident}/post-mortem', [IncidentController::class, 'postMortem'])->name('incidents.post-mortem');

    Route::get('deploy', [DeployController::class, 'index'])->name('deploy.index');
    Route::get('deploy/active', [DeployController::class, 'active'])->name('deploy.active');
    Route::get('deploy/state', [DeployController::class, 'state'])->name('deploy.state');
    Route::post('deploy', [DeployController::class, 'store'])->name('deploy.store');

    Route::get('analytics', [AnalyticsController::class, 'index'])->name('analytics.index');
    Route::get('news', NewsController::class)->name('news.headlines');
    Route::get('analytics/live', [AnalyticsController::class, 'live'])->name('analytics.live');
    Route::post('analytics', [AnalyticsController::class, 'store'])->name('analytics.store');
    Route::delete('analytics/{site}', [AnalyticsController::class, 'destroy'])->name('analytics.destroy');

    Route::middleware(EnsureRestrictedAccess::class)->prefix('company')->name('company.')->group(function () {
        Route::get('/', [CompanyController::class, 'show'])->name('show');
        Route::put('/', [CompanyController::class, 'update'])->name('update');
    });

    // Admins only. Editing and deleting keep the trail: the booked entry is reversed, never changed or removed.
    Route::middleware(EnsureRestrictedAccess::class)->prefix('bookkeeping')->name('bookkeeping.')->group(function () {
        Route::get('/', [BookkeepingEntryController::class, 'index'])->name('index');
        Route::get('new/{type}', [BookkeepingEntryController::class, 'create'])->whereIn('type', ['income', 'expense', 'journal'])->name('create');
        Route::post('entries', [BookkeepingEntryController::class, 'store'])->name('store');
        Route::get('entries/{entry}', [BookkeepingEntryController::class, 'show'])->name('show');
        Route::post('entries/{entry}/settle', [BookkeepingEntryController::class, 'settle'])->name('settle');
        Route::get('entries/{entry}/edit', [BookkeepingEntryController::class, 'edit'])->name('edit');
        Route::post('entries/{entry}', [BookkeepingEntryController::class, 'update'])->name('update');
        Route::post('entries/{entry}/reverse', [BookkeepingEntryController::class, 'reverse'])->name('reverse');
        Route::get('return/{year}/{quarter}', [BookkeepingReportController::class, 'vatReturn'])->whereNumber('year')->whereIn('quarter', ['1', '2', '3', '4'])->name('return');
        Route::get('year/{year}', [BookkeepingReportController::class, 'year'])->whereNumber('year')->name('year');
        Route::get('return/{year}/{quarter}/pdf', [BookkeepingReportController::class, 'vatReturnPdf'])->whereNumber('year')->whereIn('quarter', ['1', '2', '3', '4'])->name('return.pdf');
        Route::get('year/{year}/pdf', [BookkeepingReportController::class, 'yearPdf'])->whereNumber('year')->name('year.pdf');
        Route::get('year/{year}/export', [BookkeepingReportController::class, 'export'])->whereNumber('year')->name('export');
        Route::post('entries/{entry}/attachments', [AttachmentController::class, 'store'])->name('attachments.store');
        Route::get('attachments/{attachment}', [AttachmentController::class, 'show'])->name('attachments.show');
        Route::post('periods/{period}/filed', [BookkeepingReportController::class, 'file'])->name('file');
        Route::get('accounts', [LedgerAccountController::class, 'index'])->name('accounts.index');
        Route::post('accounts', [LedgerAccountController::class, 'store'])->name('accounts.store');
        Route::post('accounts/{account}', [LedgerAccountController::class, 'rename'])->name('accounts.rename');
        Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
        Route::get('invoices/new', [InvoiceController::class, 'create'])->name('invoices.create');
        Route::post('invoices', [InvoiceController::class, 'store'])->name('invoices.store');
        Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->whereNumber('invoice')->name('invoices.show');
        Route::get('invoices/{invoice}/edit', [InvoiceController::class, 'edit'])->whereNumber('invoice')->name('invoices.edit');
        Route::post('invoices/{invoice}', [InvoiceController::class, 'update'])->whereNumber('invoice')->name('invoices.update');
        Route::post('invoices/{invoice}/delete', [InvoiceController::class, 'destroy'])->whereNumber('invoice')->name('invoices.destroy');
        Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->whereNumber('invoice')->name('invoices.pdf');
        Route::post('invoices/{invoice}/issue', [InvoiceController::class, 'issue'])->whereNumber('invoice')->name('invoices.issue');
        Route::post('invoices/{invoice}/credit', [InvoiceController::class, 'credit'])->whereNumber('invoice')->name('invoices.credit');
        Route::post('invoices/{invoice}/paid', [InvoiceController::class, 'paid'])->whereNumber('invoice')->name('invoices.paid');
    });

    Route::middleware(EnsureRestrictedAccess::class)->prefix('taxes')->name('taxes.')->group(function () {
        Route::get('/', [TaxDocumentController::class, 'index'])->name('index');
        Route::post('/', [TaxDocumentController::class, 'store'])->name('store');
        Route::get('{document}', [TaxDocumentController::class, 'show'])->whereNumber('document')->name('show');
        Route::post('{document}/delete', [TaxDocumentController::class, 'destroy'])->whereNumber('document')->name('destroy');
    });

    Route::middleware(EnsureRestrictedAccess::class)->prefix('hours')->name('hours.')->group(function () {
        Route::get('/', [HoursController::class, 'index'])->name('index');
        Route::post('/', [HoursController::class, 'store'])->name('store');
        Route::get('entries/{timeEntry}/edit', [HoursController::class, 'edit'])->name('edit');
        Route::put('entries/{timeEntry}', [HoursController::class, 'update'])->name('update');
        Route::delete('entries/{timeEntry}', [HoursController::class, 'destroy'])->name('destroy');
        Route::post('entries/{timeEntry}/unmark', [HoursController::class, 'unmark'])->name('unmark');
        Route::post('bill', [HoursController::class, 'bill'])->name('bill');
        Route::get('year/{year}/csv', [HoursController::class, 'csv'])->whereNumber('year')->name('csv');
        Route::get('year/{year}/pdf', [HoursController::class, 'pdf'])->whereNumber('year')->name('pdf');
    });

    Route::middleware(EnsureRestrictedAccess::class)->prefix('clients')->name('clients.')->group(function () {
        Route::get('/', [ClientController::class, 'index'])->name('index');
        Route::post('/', [ClientController::class, 'store'])->name('store');
        Route::put('{client}', [ClientController::class, 'update'])->name('update');
    });

    Route::middleware(EnsureRestrictedAccess::class)->group(function () {
        Route::prefix('contacts')->name('contacts.')->group(function () {
            Route::get('/', [ContactController::class, 'index'])->name('index');
            Route::post('/', [ContactController::class, 'store'])->name('store');
            Route::get('{contact}', [ContactController::class, 'show'])->whereNumber('contact')->name('show');
            Route::put('{contact}', [ContactController::class, 'update'])->whereNumber('contact')->name('update');
            Route::delete('{contact}', [ContactController::class, 'destroy'])->whereNumber('contact')->name('destroy');
            Route::post('{contact}/interactions', [ContactController::class, 'storeInteraction'])->whereNumber('contact')->name('interactions.store');
            Route::delete('{contact}/interactions/{interaction}', [ContactController::class, 'destroyInteraction'])->whereNumber(['contact', 'interaction'])->name('interactions.destroy');
            Route::post('{contact}/files', [ContactController::class, 'storeFile'])->whereNumber('contact')->name('files.store');
            Route::delete('{contact}/files/{upload}', [ContactController::class, 'destroyFile'])->whereNumber(['contact', 'upload'])->name('files.destroy');
            Route::post('{contact}/prospect', [ContactController::class, 'makeProspect'])->whereNumber('contact')->name('make-prospect');
            Route::post('{contact}/client', [ContactController::class, 'makeClient'])->whereNumber('contact')->name('make-client');
            Route::post('{contact}/link', [ContactController::class, 'link'])->whereNumber('contact')->name('link');
        });
        Route::post('prospects/{prospect}/contact', [ContactController::class, 'linkProspect'])->whereNumber('prospect')->name('prospects.contact');
        Route::post('clients/{client}/contact', [ContactController::class, 'linkClient'])->whereNumber('client')->name('clients.contact');
    });

    Route::get('reminders', [ReminderController::class, 'index'])->name('reminders.index');
    Route::post('reminders', [ReminderController::class, 'store'])->name('reminders.store');
    Route::put('reminders/{reminder}', [ReminderController::class, 'update'])->name('reminders.update');
    Route::post('reminders/{reminder}/complete', [ReminderController::class, 'complete'])->name('reminders.complete');
    Route::post('reminders/{reminder}/reopen', [ReminderController::class, 'reopen'])->name('reminders.reopen');
    Route::post('reminders/{reminder}/snooze', [ReminderController::class, 'snooze'])->name('reminders.snooze');
    Route::delete('reminders/{reminder}', [ReminderController::class, 'destroy'])->name('reminders.destroy');
});
