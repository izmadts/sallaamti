<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use App\Models\BlogPost;
use App\Notifications\Channels\WebPushChannel;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Fix for shared hosting MySQL key length limit
        Schema::defaultStringLength(191);

        // Bad Gateway (29 Dec 2026): a request whose queries add up to over
        // 1 s is logged with its page, next to LogSlowRequests' page timing.
        \Illuminate\Support\Facades\DB::whenQueryingForLongerThan(1000, function ($connection) {
            rescue(fn () => \Illuminate\Support\Facades\Log::warning('Slow queries', [
                'ms' => (int) $connection->totalQueryDuration(),
                'path' => app()->runningInConsole() ? 'console' : '/' . ltrim(request()->path(), '/'),
                'user' => app()->runningInConsole() ? null : request()->user()?->id,
            ]), null, false);
        });

        // A new in-app notification clears the member's cached unread count,
        // so the app's badge shows it on its next ask.
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Notifications\Events\NotificationSent::class, function ($event) {
            if ($event->channel === 'database' && $event->notifiable instanceof \App\Models\User) {
                \App\Support\UnreadNotifications::forget($event->notifiable->id);
            }
        });

        // The 'admin' and 'super_admin' roles are always a full,
        // unrestricted bypass for every permission check (via
        // $user->can(...), @can, can: middleware, authorize()) — granular
        // permissions (see PermissionCatalog) exist to hand a LIMITED staff
        // role access to specific admin areas without also granting them
        // the full admin role; they never narrow what an actual admin can
        // already do. super_admin has the exact same access as admin — the
        // only difference is it's protected from being touched by a plain
        // admin (see UserManagementController).
        Gate::before(function ($user, string $ability) {
            if ($user->hasRole(['admin', 'super_admin'])) {
                return true;
            }

            // Whoever may edit or delete something may also see its list
            // (audit 25 Dec 2026: a staff member with "Community Posts: edit"
            // got 403 on the Community Posts page itself).
            if (str_ends_with($ability, '.view') && in_array(substr($ability, 0, -5), array_keys(\App\Support\PermissionCatalog::RESOURCES), true)) {
                $resource = substr($ability, 0, -5);
                foreach (['manage', 'delete'] as $action) {
                    if (rescue(fn () => $user->checkPermissionTo("{$resource}.{$action}"), false, false)) {
                        return true;
                    }
                }
            }

            return null;
        });

        // Lets Notification classes return 'webpush' from via() the same way
        // they already return 'mail'/'database'.
        Notification::extend('webpush', fn ($app) => $app->make(WebPushChannel::class));

        // Quran admissions, counseling bookings and challenge joins become leads.
        \App\Support\ModuleLeads::register();

        // Daily tasks are marked when the member does them (levels plan, part 2).
        \App\Services\DailyTasks::register();

        // Antique donor badges and automatic Wall posts (levels plan).
        \App\Services\Badges::register();

        // Donation transparency: match each fund's expenses to its donations.
        \App\Services\DonationTransparency::register();

        // A new account made through a member's link (cookie on the website,
        // "ref" from the app) is linked to that member (levels plan).
        \App\Models\User::created(function (\App\Models\User $u) {
            try {
                $code = request()->cookie(\App\Services\Referrals::COOKIE) ?: request()->input('ref');
                if (is_string($code) && $code !== '') {
                    \App\Services\Referrals::attach($u, $code);
                }
            } catch (\Throwable $e) {
                report($e);
            }
        });

        // Throttles SendBulkEmailJob/SendBulkWhatsappJob (admin bulk
        // messaging) regardless of campaign size — 15/minute keeps Gmail
        // SMTP (500/day cap) comfortably safe even sending non-stop for
        // hours; WhatsApp Cloud API has its own per-second tiers this stays
        // well under too.
        RateLimiter::for('bulk-email', fn () => Limit::perMinute(15));
        RateLimiter::for('bulk-whatsapp', fn () => Limit::perMinute(15));

        // db.* translation keys are the verbatim English string (see
        // App\Models\Translation) — so an untranslated string (including all
        // of English itself, which is never seeded) should fall back to that
        // verbatim text instead of showing the raw "db.Some String" key.
        Lang::handleMissingKeysUsing(function (string $key) {
            return str_starts_with($key, 'db.') ? substr($key, 3) : $key;
        });

        // Share latest 2 blog posts with the shared footer partial (used by both
        // the guest layout and the authenticated app layout). Cached (SEO
        // Agent backlog #3, 15 Nov 2026, home-page-slow investigation): this
        // runs on EVERY page on the site (footer is global), not just home —
        // a new blog post being up to 5 minutes late to appear in the footer
        // is a fine trade for not re-querying it on every single request.
        View::composer('partials.footer', function ($view) {
            try {
                $footerPosts = Cache::remember('home.footer_posts', 300, fn () => \App\Models\BlogPost::where('status', 'published')
                    ->orderByDesc('published_at')
                    ->take(2)
                    ->get());
            } catch (\Exception $e) {
                $footerPosts = collect();
            }

            $view->with('footerPosts', $footerPosts);
        });

        // Shares the current user's Nikah-profile completion percentage with
        // the banner component, dropped into layouts.app once, globally —
        // same pattern as the footer composer above. Only Nikah users (i.e.
        // those who have started a Nikah profile) ever see this nudge; it's
        // null for everyone else so the banner stays hidden.
        View::composer('components.profile-completion-banner', function ($view) {
            $nikahProfile = auth()->check() ? auth()->user()->nikahProfile : null;

            $view->with([
                'profileCompletionPercent' => $nikahProfile?->completenessPercentage(),
                'profileMissingFields' => $nikahProfile?->missingFields() ?? [],
            ]);
        });

        // Powers the Sallaamti Wall nav popover (a live-preview teaser) on
        // both the authenticated nav and the guest topbar — same
        // try/catch-and-fall-back-empty pattern as the footer composer above.
        View::composer(['layouts.navigation', 'layouts.guest'], function ($view) {
            try {
                $latestApprovedDua = Cache::remember('home.latest_approved_dua', 300, fn () => \App\Models\DuaRequest::where('status', 'approved')
                    ->orderByDesc('created_at')
                    ->first());
            } catch (\Exception $e) {
                $latestApprovedDua = null;
            }

            $view->with('latestApprovedDua', $latestApprovedDua);
        });

        // Daily ayah/hadith widget — same content for every visitor on a
        // given day (see DailyContent::forToday()), shown to guests and
        // members alike, so it's composed onto both places it appears.
        View::composer('components.daily-content-widget', function ($view) {
            try {
                // Keyed by date, not a fixed TTL — forToday() picks
                // deterministically from the whole active pool, so the
                // cached value is correct all day and simply stops being
                // read once the date rolls over.
                $dailyContent = Cache::remember('home.daily_content.' . now()->toDateString(), now()->endOfDay(), fn () => \App\Models\DailyContent::forToday());
            } catch (\Exception $e) {
                $dailyContent = null;
            }

            $view->with('dailyContent', $dailyContent);
        });
    }

    public function register(): void
    {
        //
    }
}