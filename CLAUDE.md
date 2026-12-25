# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

Sallaamti (sallaamti.com): a Laravel 12 website + JSON API for an Islamic community platform. It covers deen education (courses, quizzes, Quran live classes, library, daily ayah/hadith), a community Wall, a nikah/matchmaking service with counselors and a commission engine, donations with public fund transparency, volunteers, and engagement levels.
This repo also serves two Flutter apps that live in separate repos: the member app (`C:\dev\SallaamtiFlutterApp`) and the Nikah Counselor app (`C:\dev\SallaamtiNikahCounselorApp`). Both talk to `routes/api.php`.

Stack: PHP 8.2+, Blade + Alpine + Tailwind (Vite), Livewire 4 / PowerGrid for some admin tables, Sanctum (API tokens), Socialite (Google/Facebook), spatie/laravel-permission, kreait/firebase (FCM push), Sentry. MySQL in dev (XAMPP) and production (cPanel shared hosting).

## Commands

```bash
# Tests (Pest, SQLite in memory via phpunit.xml)
C:/xampp/php/php.exe vendor/bin/pest
C:/xampp/php/php.exe vendor/bin/pest tests/Feature/DailyTasksTest.php
C:/xampp/php/php.exe vendor/bin/pest --filter="streak"
```
- Do NOT run `php artisan test` or `composer test`: they have hit the real local MySQL database. Always call Pest directly.
- About 20 tests were already failing before Dec 2026 (ProfileTest, LibraryApiTest, LibraryItemNotificationTest, Auth/*). Compare against that list before you blame your change.

```bash
npm run dev          # Vite
npm run build        # production assets
composer dev         # serve + queue:listen + pail + vite together
vendor/bin/pint      # code style
```

Node scripts in this repo must use `.cjs`, because package.json is `"type": "module"`.

## Deployment

The owner deploys production by hand. Do not try to deploy. After pushing, list what the owner has to run: new migrations, seeders, cache clears. On the server that is:
`git pull && php artisan migrate --force && php artisan optimize:clear`, plus any `db:seed --class=... --force`.
`docs/deployment.md` describes an optional GitHub-webhook → flag-file → cron deploy (`DeployWebhookController`, CSRF-exempt and HMAC-verified).

The scheduler (`routes/console.php`) depends on the cPanel `schedule:run` cron. `leads:release-stale` is deliberately commented out (see the note there). The wall batch time is read from Settings on every tick, wrapped in `rescue()`, because the settings table may not exist yet.

## Architecture

**Route surfaces** (`bootstrap/app.php` holds the middleware aliases):
- `routes/web.php`: public site and member area. Role-scoped areas: `/admin` (`admin`; some routes `admin.only`), `/teacher`, `/counselor`, `/matchmaker`, plus blog management (`blog.manage`). Controllers are grouped in matching folders under `app/Http/Controllers/` (`Admin`, `Teacher`, `Counselor`, `Matchmaker`, `Public`).
- `routes/api.php`: everything sits under `/api/v1` (`App\Http\Controllers\Api\V1`). It uses `auth:sanctum` + `active.api`, plus `email.verified.api` and `api.matchmaker` where needed. Responses go through `app/Http/Resources`.
- Web middleware stack: `SetLocale`, `MaintenanceMode`, `EnsureUserIsActive`, `TrackIntendedUrlForGuests`, `FirePendingMetaPurchase`, `TrackReferralLink`.

**Authorization**: spatie roles. The `admin` role is a full bypass through `Gate::before` in `AppServiceProvider`. Staff get granular permissions defined in `app/Support/PermissionCatalog.php`. Users and Integrations stay admin-role-only. Policies exist only for `Lead` and `NikahProfile`. `feature` middleware (`EnsureFeatureUnlocked`) gates features by member level.

**App build compatibility**: the Flutter apps send an `X-App-Build` header. Older builds stay in use for a long time, so never change an API response shape for everyone. Give the new shape only to builds at or above a threshold constant and keep the old fields. Examples: `FUNDS_FROM_BUILD = 62` in `Api\V1\DonationController`; Q&A sends `answer` as plain text and adds `answer_html` for build 65+.

**Settings and integrations**: runtime config lives in the `settings` table (`Setting::get()` / the `setting()` helper in `app/Helpers/settings.php`), edited in Admin > Settings / Integrations. This includes social credentials, WhatsApp, and schedule times. There are two separate Facebook apps on purpose: `facebook_client_*` for login and `facebook_posting_client_*` for Page auto-posting. Never merge them or fall back from one to the other. WhatsApp broadcast (`WhatsappNotifier`, `SendWhatsappBroadcastJob`) is built but stays off behind `whatsapp_notifications_enabled`.

**Translations**: English/Urdu. Languages and translation rows live in the DB (`Language`, `Translation`). `Translation::applyToTranslator()` loads them into Laravel's translator, cached per locale. Keys look like `__('db.some.key')`. `TranslationKeyScanner` finds used keys that have no Urdu row yet, for the admin Translations page. The API locale is set by `SetApiLocale`.

**Domain logic** sits in `app/Services` (e.g. `DailyTasks`, `Badges`, `Referrals`, `VolunteerGate`, `DonationTransparency`, `MemberJourney`, `MemberSocial`, `CommunityPostPublisher`, `PushNotificationService`, `MetaConversionsApi`, `Matchmaking/*`, `SocialPublishing/*`) and `app/Support` (e.g. `WallFeed`, `LeadJourney`, `NcClientState`, `DeviceTrust`, `HtmlSanitizer`). Controllers stay thin. Fan-out notifications and bulk email/WhatsApp run as queued jobs in `app/Jobs`. Push goes through FCM (device tokens) and web push.

Key domain rules:
- **Levels/engagement**: 100 levels, and a level never drops. Daily tasks are capped at 20 stars/day. Donations earn stars at 50 Rs = 1 star, only after admin confirmation, and the stars are reversed on refund. Donation amounts are never public. Volunteer gate: Level 5 + the 40-day five-prayer challenge + two required courses (Quran Do's & Don'ts, Tawheed). Existing volunteers are exempt.
- **Donations**: 5 funds. Expenses are allocated first-in-first-used against donations. Receipts show on the public `/transparency` page without beneficiary identity.
- **Leads**: exactly six statuses (New, Follow-up, Account Created, Profile · Payment Pending, Verified, Closed). The `leads:sync-statuses` and `leads:data-check` commands exist; run them with `--dry-run` first.
- **Matchmaking privacy**: since 25 Dec 2026 a plain counselor sees their client's phone masked (0345•••4567, `LeadGuard::phoneForViewer`, API `phone_display`) with only Call + WhatsApp buttons, and every tap is logged (`x-phone-actions :lead`, POST `clients/{lead}/contact`). Office staff see it in full. The client's progress link stays copy-link only. Counselors only open/shortlist `NikahProfile::matchmakerVisible()` profiles (or their own clients'). Since 24 Dec 2026 a plain counselor has no free Browse at all: `App\Support\ClientCandidatePool` limits them to candidates matching one of their verified clients' requirements (admin / `leads.manage` are not limited).
- **Meta Purchase** fires when a nikah fee is confirmed. Its event_id is `nikah_fee_<profile id>`, shared by CAPI, the browser Pixel and the app SDK.
- **Lead anti-fraud** (25 Dec 2026, `App\Support\LeadGuard` + `LeadIdentityLock`): a counselor (and a `leads.manage` user on their own lead) can't close a lead: Closed / Not Interested / Wrong Number becomes a `LeadCloseRequest` with a reason that the admin approves or rejects (Admin > Leads > Close Requests). The office's name/phone/email/source/gender/city/looking_for can't be changed by a counselor, only filled when empty. Max 3 follow-ups (`follow_up_count`, reset on progress statuses), next call ≤ 30 days ahead. `leads:remind-counselors` nudges NCs daily at 10:00.
- **Office counselor** (25 Dec 2026, `App\Support\CounselorSwitch`): once the office has put a counselor on a member's lead, the member can't pick another counselor or go back to self-service (app or website) without the admin: it becomes a `CounselorChangeRequest` (Admin > Leads > Counselor Changes). The verified-profile commission goes to that office counselor, whoever uploaded the receipt. A new profile is joined to the open office lead with the same phone (`Lead::linkProfile`; `leads:link-profiles` for old ones).
- **Live DB: no foreign keys** in new migrations. `constrained()` to users/leads fails there with errno 150 and leaves a half-made table. Use indexed id columns and clean up in code.
- **Wall**: download is offered only on admin Community Posts, never on members' duas.
- Overlapping `User` / `NikahProfile` fields (e.g. city) are kept in sync both ways. New app endpoints that replace old guest web flows also match existing records by email/phone.

**Quran/hadith text**: never type Arabic or translations yourself. Copy them by script from quran.com / hadith-api. Translations: Jalandhari (Urdu) and Saheeh International (English). Hadith come from Bukhari/Muslim. The seeders (`DailyAyatSeeder`, `DailyHadithSeeder`, Quran course seeders) have tests that verify the text.

## Conventions

- UI: colourful, filled brand-colour buttons/cards/icons with hover lift. Every form and action shows visible validation and status messages. Bigger forms use dropdowns for fields with a fixed set of values. Admin pages are mobile first (e.g. leads show as cards on phones).
- Blade: use `@php ... @endphp` blocks. A one-line `@php(...)` with nested array access has broken parsing before.
- Never commit APKs, `.env`, Firebase credentials, SQL dumps or zips.
- On Windows Git Bash, heredocs, `sed` and `node -e` swallow backslashes and `$`, which corrupts PHP namespaces and variables. Edit PHP with the Edit/Write tools.
