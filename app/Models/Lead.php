<?php

namespace App\Models;

use App\Services\MetaConversionsApi;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class Lead extends Model
{
    use HasFactory;

    protected $fillable = [
        'follow_up_count',
        'name',
        'gender',
        'phone',
        'email',
        'city',
        'looking_for',
        'source',
        'status',
        'assigned_to',
        'notes',
        'next_follow_up_at',
        'nikah_profile_id',
        'progress_link_token',
        'nikah_package_id',
        'package',
        'package_price',
        'package_started_at',
        'package_expires_at',
        'pending_package_id',
        'package_payment_method',
        'package_payment_reference',
        'package_payment_screenshot',
        'package_payment_status',
        'package_payment_rejection_reason',
        'account_setup_skipped_at',
        'created_by',
        'interest',
        'origin',
        'meta_lead_id',
    ];

    // What the lead is for (owner, 5 Dec 2026). [label, background, text colour]
    public const INTERESTS = [
        'nikah' => ['Nikah', '#fce7f3', '#9d174d'],
        'family_counseling' => ['Family Counseling', '#e0e7ff', '#3730a3'],
        'quran' => ['Quran', '#dcfce7', '#166534'],
        'rijal_al_fajr' => ['Rijal al-Fajr', '#fef3c7', '#92400e'],
        'courses' => ['Courses / Skills', '#e0f2fe', '#075985'],
        'other' => ['Other', '#f3f4f6', '#374151'],
    ];

    // Where the lead was created. Set automatically (see booted()).
    public const ORIGINS = [
        'admin_panel' => 'Admin panel',
        'nc_app' => 'Counselor app',
        'nc_web' => 'Counselor web panel',
        'counselor' => 'Counselor',
        'member_app' => 'Member app',
        'website' => 'Website',
        'member_self' => 'Member (chose a counselor)',
        'self_profile' => 'Member (own Nikah profile)',
        'system' => 'System',
    ];

    // Lead::createForSelfMadeProfile() (29 Dec 2026). Until a counselor holds
    // it, such a lead gives way to a real lead for the same person.
    public const SELF_PROFILE_ORIGIN = 'self_profile';

    // Owner (23 Dec 2026): the phone card shows enough to understand a lead
    // at a glance. Facebook-form leads carry "Kis ke liye" and "Fee" in their
    // first notes line (written by the morning lead import), so read them
    // from there; anything a person typed later is the "last note".
    public function cardFacts(): array
    {
        $notes = (string) $this->notes;
        $who = null;
        if (preg_match('/Kis ke liye:\s*([^|\n]+)/u', $notes, $m)) {
            $raw = trim($m[1]);
            $who = [
                'self' => 'Apne liye', 'daughter' => 'Beti', 'son' => 'Beta', 'sister' => 'Behan', 'brother' => 'Bhai',
                'اپنے لیے' => 'Apne liye', 'بیٹی' => 'Beti', 'بیٹا' => 'Beta', 'بہن' => 'Behan', 'بھائی' => 'Bhai',
            ][$raw] ?? ($raw !== '' && $raw !== 'other' ? $raw : null);
        }
        if ($who === null && $this->looking_for) {
            $who = $this->looking_for === 'self' ? 'Apne liye' : 'Ghar wale ke liye';
        }

        $fee = null;
        if (preg_match('/Fee:\s*([^|\n]+)/u', $notes, $m)) {
            $f = mb_strtolower($m[1]);
            $fee = str_contains($f, 'aaj') ? 'today' : (str_contains($f, 'hafte') ? 'week' : null);
        }

        $lastNote = collect(preg_split('/\r?\n/', $notes))
            ->map(fn ($l) => trim($l))
            ->filter(fn ($l) => $l !== '' && ! str_starts_with($l, 'Meta lead form:'))
            ->last();

        return [
            'gender' => ['male' => 'Mard', 'female' => 'Aurat'][$this->gender] ?? null,
            'who' => $who,
            'fee' => $fee,
            'last_note' => $lastNote,
        ];
    }

    // Owner, 28 Dec 2026 (screenshot of the NC list): one clear tag per lead
    // for where the client is: no account yet, account made, making the
    // profile (x%), profile made and the fee pending, fee sent (admin
    // checking), verified, rejected. Same on the website (<x-lead-stage>)
    // and in the NC app ('stage' in factsPayload()).
    public const STAGES = [
        'no_account' => ['🆕', 'No account yet', '#f3f4f6', '#374151'],
        'account' => ['👤', 'Account made, no profile yet', '#cffafe', '#155e75'],
        'making_profile' => ['✍️', 'Making the profile', '#fef3c7', '#92400e'],
        'fee_pending' => ['💵', 'Profile made, fee pending', '#ffedd5', '#9a3412'],
        'fee_sent' => ['🧾', 'Fee sent, admin checking', '#e0e7ff', '#3730a3'],
        'verified' => ['✅', 'Verified', '#059669', '#ffffff'],
        'rejected' => ['⛔', 'Rejected', '#fee2e2', '#b91c1c'],
        'profile_deleted' => ['🗑️', 'Profile deleted', '#f3f4f6', '#6b7280'],
    ];

    /** @return array{key: string, icon: string, label: string, bg: string, fg: string, percent: ?int} */
    public function clientStage(): array
    {
        $p = $this->nikah_profile_id ? $this->nikahProfile : null;
        $percent = null;
        if ($this->nikah_profile_id && ! $p) {
            $key = 'profile_deleted';
        } elseif (! $p) {
            $key = in_array($this->status, self::REGISTERED_STATUSES, true) ? 'account' : 'no_account';
        } elseif ($p->verification_status === 'verified' && $p->payment_status === 'confirmed') {
            $key = 'verified';
        } elseif ($p->verification_status === 'rejected' || $p->payment_status === 'rejected') {
            $key = 'rejected';
        } elseif ($p->payment_status === 'submitted') {
            $key = 'fee_sent';
        } else {
            $percent = $p->completenessPercentage();
            $key = $percent < 50 ? 'making_profile' : 'fee_pending';
        }
        [$icon, $label, $bg, $fg] = self::STAGES[$key];

        return ['key' => $key, 'icon' => $icon, 'label' => self::translateLabel($label), 'bg' => $bg, 'fg' => $fg, 'percent' => $percent];
    }

    // Owner, 29 Dec 2026: the facts the admin's lead list shows, for the NC
    // app (the website uses <x-lead-facts>, built on the same data). The list
    // query adds the journey columns; a single lead falls back to relations.
    public function factsPayload(): array
    {
        $facts = $this->cardFacts();
        $p = $this->nikah_profile_id ? $this->nikahProfile : null;
        $batches = $this->proposalBatches ?? collect();
        $matched = $this->has_matched_proposal ?? $batches->contains(fn ($b) => $b->proposals->contains('response', 'interested'));
        $sent = $this->has_sent_batch ?? $batches->contains('status', 'sent');
        $shortlisted = (int) ($this->shortlist_items_count ?? $this->shortlistItems()->count());
        $hasReq = $this->requirement_exists ?? (bool) $this->requirement;

        $profile = null;
        if ($this->nikah_profile_id) {
            $profile = $p ? [
                'id' => $p->id,
                'verification_status' => $p->verification_status ?: 'pending',
                'payment_status' => $p->payment_status,
                'fee_due' => $p->verification_status !== 'verified' && in_array($p->payment_status, ['unpaid', 'rejected'], true) && (float) $p->applicableVerificationFee() > 0,
                'fee_sent' => $p->payment_status === 'submitted',
                'age' => $p->age,
                'city' => $p->city,
            ] : ['id' => $this->nikah_profile_id, 'deleted' => true];
        }

        return [
            'stage' => $this->clientStage(),
            'profile' => $profile,
            'gender_label' => $facts['gender'],
            'city' => $this->city,
            'who' => $facts['who'],
            'fee_hint' => $facts['fee'],
            'last_note' => $facts['last_note'] ? \Illuminate\Support\Str::limit($facts['last_note'], 160) : null,
            'origin' => self::originLabel($this->origin),
            'created_by' => $this->createdBy?->name,
            'assigned_at' => $this->assigned_at?->toIso8601String(),
            'package_payment_sent' => $this->package_payment_status === 'submitted',
            // matched / proposal_sent / shortlisted / requirements / null
            'journey' => $matched ? 'matched' : ($sent ? 'proposal_sent' : ($shortlisted > 0 ? 'shortlisted' : ($hasReq ? 'requirements' : null))),
            'shortlisted' => $shortlisted,
        ];
    }

    public static function interestLabel(?string $key): string
    {
        return self::INTERESTS[$key][0] ?? self::INTERESTS['nikah'][0];
    }

    public static function interestStyle(?string $key): string
    {
        $i = self::INTERESTS[$key] ?? self::INTERESTS['nikah'];

        return "background:{$i[1]};color:{$i[2]}";
    }

    public static function originLabel(?string $key): ?string
    {
        return $key ? (self::ORIGINS[$key] ?? ucfirst(str_replace('_', ' ', $key))) : null;
    }

    /** Works out where a lead is being created from the current request. */
    public static function detectOrigin(): string
    {
        if (app()->runningInConsole() && !app()->runningUnitTests()) {
            return 'system';
        }
        $path = ltrim(request()->path(), '/');

        return match (true) {
            str_starts_with($path, 'api/v1/matchmaker') => 'nc_app',
            str_starts_with($path, 'api/') => 'member_app',
            str_starts_with($path, 'matchmaker') => 'nc_web',
            str_starts_with($path, 'admin') => 'admin_panel',
            default => 'website',
        };
    }

    // Lead lifecycle statuses (owner, 12 Nov 2026): one list for every
    // screen, API and validation rule. Order here = priority order used for
    // sorting ("who needs attention first"). `bg`/`fg` = badge colours (inline styles: the committed CSS
    // build has no new Tailwind classes).
    // Matched is staff-only (owner, 13 Nov 2026): an accepted interest only
    // shares contact details, it is not a rishta.
    // `auto` = set by the system from the linked account/profile (see
    // syncAutoStatus()); staff can still pick any status by hand.
    public const STATUSES = [
        // Owner, 21 Nov 2026: New, Follow-up, Account Created, Profile ·
        // Payment Pending, Verified, Closed. Owner, 30 Nov 2026: plus
        // Contacted, No WhatsApp, Wrong Number, Not Interested. Order here =
        // the order on screens and in the "priority" sort.
        // (Key 'contacted' is shown as "Follow-up" — kept from before so no
        // data has to move; the new "Contacted" step is 'reached'.)
        'new'                => ['label' => 'New',                         'bg' => '#dbeafe', 'fg' => '#1e40af', 'auto' => false],
        'reached'            => ['label' => 'Contacted',                   'bg' => '#e0e7ff', 'fg' => '#3730a3', 'auto' => false],
        'contacted'          => ['label' => 'Follow-up',                   'bg' => '#fef9c3', 'fg' => '#854d0e', 'auto' => false],
        'no_whatsapp'        => ['label' => 'No WhatsApp',                 'bg' => '#fae8ff', 'fg' => '#86198f', 'auto' => false],
        'account_registered' => ['label' => 'Account Created',             'bg' => '#cffafe', 'fg' => '#155e75', 'auto' => true],
        'pending_payment'    => ['label' => 'Profile · Payment Pending',   'bg' => '#ffedd5', 'fg' => '#9a3412', 'auto' => true],
        'verified'           => ['label' => 'Verified',                    'bg' => '#059669', 'fg' => '#ffffff', 'auto' => true],
        'closed'             => ['label' => 'Closed',                      'bg' => '#f3f4f6', 'fg' => '#4b5563', 'auto' => false],
    ];

    // Old status key => current one. Applied as a data migration by
    // leads:sync-statuses, with a timeline note per lead. (Not Interested
    // and Wrong Number are statuses again since 30 Nov 2026.)
    public const LEGACY_STATUS_MAP = [
        'hot' => 'contacted',
        'interested' => 'contacted',
        'registered' => 'pending_payment',
        'paid' => 'verified',
        'matched' => 'verified',
    ];

    // No call-back needed for these, so they never show in "Follow-ups Due".
    // Owner, 29 Dec 2026: Wrong Number and Not Interested are no longer
    // statuses (website and both apps): such leads are Closed, the old
    // status kept as the close reason. Old leads and history rows still
    // carry these keys, so they keep a label; older app builds that still
    // send them are turned into Closed + that reason (mapRetiredStatus).
    public const RETIRED_STATUSES = [
        'not_interested' => 'Not Interested',
        'number_not_valid' => 'Wrong Number',
    ];

    // A retired status sent by an older form / app build becomes Closed,
    // with the old status in front of the close reason.
    public static function mapRetiredStatus(\Illuminate\Http\Request $request): void
    {
        $status = $request->input('status');
        if (! is_string($status) || ! isset(self::RETIRED_STATUSES[$status])) {
            return;
        }
        $reason = trim((string) $request->input('close_reason'));
        $label = self::RETIRED_STATUSES[$status];
        $request->merge([
            'status' => 'closed',
            'close_reason' => $reason === '' ? $label : (str_starts_with($reason, $label) ? $reason : $label . ': ' . $reason),
        ]);
    }

    // "Registered" on every card and filter (owner, 29 Dec 2026): the client
    // made an account on Sallaamti: Account Created, Profile · Payment
    // Pending or Verified.
    public const REGISTERED_STATUSES = ['account_registered', 'pending_payment', 'verified'];

    public const NO_FOLLOW_UP_STATUSES = ['verified', 'not_interested', 'number_not_valid', 'closed'];

    // Dead ends: not anyone's open task.
    public const INACTIVE_STATUSES = ['not_interested', 'number_not_valid', 'closed'];

    // The system may move a lead automatically only while it is in one of
    // these; a staff decision (Not Interested, Wrong Number, Closed) is
    // never overwritten.
    public const AUTO_FROM_STATUSES = ['new', 'reached', 'contacted', 'no_whatsapp', 'account_registered', 'pending_payment', 'verified'];

    // The system may move a lead from $from to $to.
    public static function canAutoMove(?string $from, ?string $to): bool
    {
        return $to && $to !== $from && in_array($from, self::AUTO_FROM_STATUSES, true);
    }

    public static function statusKeys(): array
    {
        return array_keys(self::STATUSES);
    }

    public static function statusRule(): string
    {
        return 'in:' . implode(',', self::statusKeys());
    }

    // value => label; $translate uses the db.* strings, falling back to
    // English when a translation row doesn't exist yet.
    public static function statusOptions(bool $translate = false): array
    {
        $out = [];
        foreach (self::STATUSES as $key => $s) {
            $out[$key] = $translate ? self::translateLabel($s['label']) : $s['label'];
        }

        return $out;
    }

    public static function statusLabel(?string $status, bool $translate = false): string
    {
        $label = self::STATUSES[$status]['label'] ?? ($status === 'late' ? self::LATE['label'] : null) ?? self::RETIRED_STATUSES[$status] ?? ucfirst(str_replace('_', ' ', (string) $status));

        return $translate ? self::translateLabel($label) : $label;
    }

    // Owner, 29 Dec 2026: a lead is "New" for 24 hours only. Still New after
    // that (nobody has called) it shows as "Late: no contact", in every
    // project (Nikah, Quran, courses ...). The stored status stays 'new':
    // the first call moves it on as before. 'late' is a filter/badge key
    // only, never a status a form can save.
    public const NEW_FOR_HOURS = 24;

    public const LATE = ['label' => 'Late: no contact', 'bg' => '#dc2626', 'fg' => '#ffffff'];

    // The status chips above a list: Late right after New.
    public static function chipStatuses(): array
    {
        $out = [];
        foreach (self::STATUSES as $key => $s) {
            $out[$key] = $s;
            if ($key === 'new') {
                $out['late'] = self::LATE + ['auto' => true];
            }
        }

        return $out;
    }

    public static function lateCutoff(): \Illuminate\Support\Carbon
    {
        return now()->subHours(self::NEW_FOR_HOURS);
    }

    public function isLate(): bool
    {
        return $this->status === 'new' && $this->created_at && $this->created_at->lt(self::lateCutoff());
    }

    public function scopeLate($query)
    {
        return $query->where('status', 'new')->where('created_at', '<', self::lateCutoff());
    }

    // Status keys a list filter accepts: every status plus 'late'.
    public static function filterKeys(): array
    {
        return array_merge(self::statusKeys(), ['late']);
    }

    // Status filter with 'late': 'new' then means New for less than 24 hours.
    public static function applyStatusFilter($query, array $keys): void
    {
        $keys = array_values(array_intersect($keys, self::filterKeys()));
        if (! $keys) {
            return;
        }
        $cutoff = self::lateCutoff();
        $plain = array_values(array_diff($keys, ['new', 'late']));
        $query->where(function ($q) use ($keys, $plain, $cutoff) {
            if ($plain) {
                $q->orWhereIn('status', $plain);
            }
            if (in_array('new', $keys, true)) {
                $q->orWhere(fn ($w) => $w->where('status', 'new')->where('created_at', '>=', $cutoff));
            }
            if (in_array('late', $keys, true)) {
                $q->orWhere(fn ($w) => $w->where('status', 'new')->where('created_at', '<', $cutoff));
            }
        });
    }

    // Status counts ['new' => n, ...] split into New (24 h) and 'late'.
    public static function splitLateCount(array $byStatus, $baseQuery): array
    {
        $late = (int) (clone $baseQuery)->reorder()->late()->count();
        $byStatus['new'] = max(0, (int) ($byStatus['new'] ?? 0) - $late);
        $byStatus['late'] = $late;

        return $byStatus;
    }

    // Badge for this lead: Late instead of New after 24 hours.
    public function displayStatusLabel(bool $translate = false): string
    {
        if ($this->isLate()) {
            return $translate ? self::translateLabel(self::LATE['label']) : self::LATE['label'];
        }

        return self::statusLabel($this->status, $translate);
    }

    public function displayStatusStyle(): string
    {
        return $this->isLate() ? 'background:' . self::LATE['bg'] . ';color:' . self::LATE['fg'] : self::statusStyle($this->status);
    }

    // Inline style for a status badge/chip.
    public static function statusStyle(?string $status): string
    {
        $s = self::STATUSES[$status] ?? ($status === 'late' ? self::LATE : null) ?? self::STATUSES['closed'] ?? ['bg' => '#f3f4f6', 'fg' => '#4b5563'];

        return "background:{$s['bg']};color:{$s['fg']}";
    }

    // SQL CASE for ORDER BY: priority position of each status.
    // Owner, 24 Dec 2026: counselor lists by call date, most urgent on top —
    // overdue calls (oldest first), then today's, then upcoming (soonest
    // first), then open leads with no date (newest first), and finished
    // leads (Closed / Not Interested / Wrong Number / Verified) at the end.
    public function scopeOrderByFollowUpPriority($query)
    {
        $done = self::NO_FOLLOW_UP_STATUSES;
        $in = implode(',', array_fill(0, count($done), '?'));
        $today = now()->toDateString();

        return $query
            ->orderByRaw("CASE WHEN status IN ({$in}) THEN 4 WHEN next_follow_up_at IS NULL THEN 3 WHEN DATE(next_follow_up_at) < ? THEN 0 WHEN DATE(next_follow_up_at) = ? THEN 1 ELSE 2 END", [...$done, $today, $today])
            ->orderByRaw("CASE WHEN status IN ({$in}) OR next_follow_up_at IS NULL THEN NULL ELSE next_follow_up_at END ASC", $done)
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    // 'overdue' | 'today' | 'upcoming' | null — colours the date on lists.
    public function followUpUrgency(): ?string
    {
        if (!$this->next_follow_up_at || in_array($this->status, self::NO_FOLLOW_UP_STATUSES, true)) {
            return null;
        }
        if ($this->next_follow_up_at->isToday()) {
            return 'today';
        }

        return $this->next_follow_up_at->isPast() ? 'overdue' : 'upcoming';
    }

    public static function statusPrioritySql(): string
    {
        $cases = '';
        foreach (self::statusKeys() as $i => $key) {
            $cases .= " WHEN '{$key}' THEN {$i}";
        }

        return "CASE status{$cases} ELSE 99 END";
    }

    private static function translateLabel(string $label): string
    {
        $t = __('db.' . $label);

        return $t === 'db.' . $label ? $label : $t;
    }

    // Shorthand/misspellings seen in free-text "Shehar:" notes and manual
    // entry that a plain case-insensitive lookup against the `cities` table
    // (see City::class, ~150k rows) won't catch on its own — checked before
    // falling back to that table. Not exhaustive; just what the owner
    // actually hit backfilling real data (15 Nov 2026).
    private const CITY_ALIASES = [
        'sailkot' => 'Sialkot',
        'pindi' => 'Rawalpindi',
        'isb' => 'Islamabad',
        'karchi' => 'Karachi',
        'khi' => 'Karachi',
        'lhr' => 'Lahore',
        'rwp' => 'Rawalpindi',
        'fsd' => 'Faisalabad',
        // The "pakistan"/"distt"/"district" strip above already turns
        // "Hyderabad, Pakistan" into plain "Hyderabad" before this map is
        // even checked, so this entry is only a safety net for an input
        // shape that regex doesn't catch cleanly — the real India/Pakistan
        // ambiguity fix is the country='Pakistan' restriction below.
        'hyderabad pakistan' => 'Hyderabad',
    ];

    // "Karachi, Pakistan" / "lahore distt" / "ISB" -> a single clean value
    // matching City::class's own casing wherever possible, so the admin
    // City filter never shows near-duplicate entries for the same real
    // city. Returns null for input with nothing left to keep.
    public static function normalizeCity(?string $raw): ?string
    {
        return self::cityAndArea($raw)[0];
    }

    /**
     * Owner, 2 Jan 2027 ("city ke sath aage area likha howa hy"): the city
     * and whatever else was written with it ("Faisal Abad Maunera Abad" ->
     * Faisalabad + Maunera Abad; "Tehsil Sahiwal Sargodha" -> Sargodha +
     * Tehsil Sahiwal). The area is kept in the lead's notes.
     *
     * @return array{0: ?string, 1: ?string}
     */
    public static function cityAndArea(?string $raw): array
    {
        $value = trim((string) $raw);
        if ($value === '') {
            return [null, null];
        }

        // "D I Khan", "D,I,Khan", "D.G.Khan".
        if (preg_match('/^d[\s.,]*([ig])[\s.,]*khan$/iu', $value, $m)) {
            return [strtolower($m[1]) === 'i' ? 'Dera Ismail Khan' : 'Dera Ghazi Khan', null];
        }

        $value = preg_replace('/\b(pakistan|distt\.?|district)\b/iu', '', $value) ?? $value;
        // Province with the city ("Dera Ismael Khan Kpk", "bhimber ajk"). A
        // value that is only a province ("Punjab") stays as it is.
        $beforeProvince = $value;
        $value = preg_replace('/\b(kpk|k\.p\.k|kp|khyber\s*pakhtunkhwa|punjab|panjab|sindh|balochistan|baluchistan|azad\s*kashmir|a\.?j\.?k|gilgit[\s-]*baltistan)\b\.?/iu', '', $value) ?? $value;
        // A city in brackets is the city ("Chak Mubark (Sargodha)" is Sargodha,
        // Chak Mubark its area); other brackets are dropped ("Karachi(As
        // Soon Shift To Lahore)", "Kohat (Kpk)" is Kohat).
        if (preg_match('/^([^(]+)\(([^)]*)\)?/u', $value, $m) && trim($m[1]) !== '') {
            $inBrackets = trim($m[2] ?? '', " .,-");
            if ($inBrackets !== '' && ($city = self::knownCity($inBrackets))) {
                $area = trim($m[1], " .,-/");

                return [$city, $area !== '' ? mb_convert_case($area, MB_CASE_TITLE, 'UTF-8') : null];
            }
            $value = $m[1];
        }
        $value = trim(preg_replace('/\s+/u', ' ', str_replace(['(', ')'], ' ', $value)));
        $value = trim($value, " \t\n\r\0\x0B,.-/");
        if ($value === '') {
            $value = trim($beforeProvince, " \t\n\r\0\x0B,.-()");
        }
        if ($value === '') {
            return [null, null];
        }

        // "Gujranwala,Kamoke", "Lahore, Punjab": the first part that is a city
        // we know; with none ("Teh, Jand Dist, Attock ...") the value stays whole.
        $title = fn (string $s) => mb_convert_case($s, MB_CASE_TITLE, 'UTF-8');
        if (str_contains($value, ',')) {
            $parts = array_values(array_filter(array_map('trim', explode(',', $value))));
            // A main city in any part first ("Teh, Jand Dist, Attock ..." is
            // Attock), then a town we know written alone ("Dhirkot , Bagh").
            foreach ([false, true] as $townsToo) {
                foreach (array_reverse($parts, true) as $i => $part) {
                    [$city, $area] = $townsToo ? [self::knownCity($part), null] : self::cityInWords($part, false);
                    if ($city) {
                        $rest = array_filter(array_merge([$area], array_slice($parts, 0, $i), array_slice($parts, $i + 1)));

                        return [$city, $rest ? $title(implode(', ', $rest)) : null];
                    }
                }
            }

            return [$title(preg_replace('/\s*,\s*/u', ', ', $value)), null];
        }

        [$city, $area] = self::cityInWords($value);

        return $city ? [$city, $area ? $title($area) : null] : [$title($value), null];
    }

    private const CITY_FILLER = ['mein', 'main', 'city', 'shehar', 'shahar', 'se', 'say', 'ka', 'ki', 'ke', 'in', 'now', 'pk', 'شہر', 'سٹی'];

    /**
     * The city in a few words and the words around it. The whole value when
     * it is a city or town we know; else a main city (App\Support\PakistanCities)
     * anywhere in it, the last one first (owner: the city is mostly written
     * last, "Khanewal Multan" is Multan), spelt right first, then one misspelt word ("Jhulam");
     * "Multan Road Lahore" is Lahore. A smaller town is only taken when it
     * is the whole value ("Lakki Marwat" stays, not "Lakki"), so an unknown
     * village is never cut into a wrong place.
     */
    private static function cityInWords(string $value, bool $townsToo = true): array
    {
        if ($townsToo && ($city = self::knownCity($value))) {
            return [$city, null];
        }
        $words = preg_split('/[\s\/]+/u', trim($value), -1, PREG_SPLIT_NO_EMPTY);
        $count = count($words);
        $area = function (array $w) {
            $w = array_filter($w, fn ($x) => ! in_array(mb_strtolower(trim($x, '.')), self::CITY_FILLER, true));

            return $w ? trim(implode(' ', $w), " .-/") : null;
        };

        foreach ([false, true] as $fuzzy) {
            for ($size = $fuzzy ? 1 : min(4, $count); $size >= 1; $size--) {
                // From the end: people write the area first, the city last.
                for ($i = $count - $size; $i >= 0; $i--) {
                    // "Multan Road": a road named after a city.
                    if (in_array(mb_strtolower($words[$i + $size] ?? ''), ['road', 'rd', 'rd.'], true)) {
                        continue;
                    }
                    // "Tehsil Sahiwal Sargodha": the tehsil's name is an area.
                    if ($i > 0 && in_array(mb_strtolower(trim($words[$i - 1], '.,')), ['tehsil', 'tehseel', 'tahsil', 'tehsel', 'teh', 'tehs'], true)) {
                        continue;
                    }
                    $slice = array_slice($words, $i, $size);
                    $city = $fuzzy
                        ? (mb_strlen($slice[0]) >= 4 ? \App\Support\PakistanCities::canonical(trim($slice[0], '.-')) : null)
                        : (\App\Support\PakistanCities::exact(implode(' ', $slice)) ?? ($size > 1 ? \App\Support\PakistanCities::exact(implode('', $slice)) : null));
                    if ($city) {
                        return [$city, $area(array_merge(array_slice($words, 0, $i), array_slice($words, $i + $size)))];
                    }
                }
            }
        }

        // A town we know written with filler words ("City Narang Mandi").
        if ($townsToo) {
            $rest = array_values(array_filter($words, fn ($x) => ! in_array(mb_strtolower(trim($x, '.')), self::CITY_FILLER, true)));
            if ($rest && count($rest) < $count && ($city = self::knownCity(implode(' ', $rest)))) {
                return [$city, null];
            }
        }

        return [null, null];
    }
    // "Area: Maunera Abad" on the notes, once.
    public static function notesWithArea(?string $notes, ?string $area): ?string
    {
        if (! $area || str_contains(mb_strtolower((string) $notes), mb_strtolower($area))) {
            return $notes;
        }

        return trim('Area: ' . $area . ($notes ? "\n" . $notes : ''));
    }

    private static function knownCity(string $value): ?string
    {
        $key = mb_strtolower($value);
        if (isset(self::CITY_ALIASES[$key])) {
            return self::CITY_ALIASES[$key];
        }
        foreach (\App\Support\PakistanCities::all() as $listed) {
            if (mb_strtolower($listed) === $key) {
                return $listed;
            }
        }

        $plain = str_replace(['.', '-', '/'], '', $value);

        return self::pakistanCityMap()[$key]
            ?? \App\Support\PakistanCities::canonical($value)
            ?? ($plain !== $value && $plain !== '' ? \App\Support\PakistanCities::canonical($plain) : null);
    }

    // Every lead/counselor city in this system is a Pakistani one — the
    // whole point of city-wise assignment is matching a lead to a
    // Pakistan-based counselor, so there's never a reason to look outside
    // it. Without this, "Hyderabad" (also a real city in India) could
    // resolve against the wrong country's row in the ~150k-row `cities`
    // table, and the lookup itself ran a LOWER(name) = ? query — the
    // function wrapping stops MySQL from using the existing `name` index at
    // all, on a table that size. Cached in memory (Pakistan is a few
    // thousand rows, not 150k) so this never touches the database inside a
    // loop (e.g. the backfill migration below, or bulk-assign's per-lead
    // normalization) — a real city is added/renamed rarely enough that a
    // day's staleness is a non-issue, and `cities:import` already fully
    // replaces the table in one go when it does happen.
    private static function pakistanCityMap(): array
    {
        return Cache::remember('lead.pakistan_city_map', now()->addDay(), function () {
            return City::query()
                ->where('country', 'Pakistan')
                ->pluck('name')
                ->mapWithKeys(fn ($name) => [mb_strtolower($name) => $name])
                ->all();
        });
    }

    // Same Pakistan-only, cached, non-functional-index-breaking approach as
    // normalizeCity() above, for the one other place a city name needs
    // resolving to something — here, its province, for
    // Admin\LeadController::counselorsForAssignment()'s same-province
    // sort. A normalized city name (from normalizeCity()) is expected in.
    public static function cityState(?string $city): ?string
    {
        if (!$city) {
            return null;
        }

        $map = Cache::remember('lead.pakistan_city_state_map', now()->addDay(), function () {
            return City::query()
                ->where('country', 'Pakistan')
                ->get(['name', 'state'])
                ->mapWithKeys(fn ($row) => [mb_strtolower($row->name) => $row->state])
                ->all();
        });

        return $map[mb_strtolower($city)] ?? null;
    }

    // Last 10 digits: 0300-1234567, +92 300 1234567 and 923001234567 all
    // become 3001234567, so a lead matches the account made with that number.
    public static function phoneKey(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        return strlen($digits) >= 10 ? substr($digits, -10) : null;
    }

    // The status the linked account/profile says this lead is at, or null
    // when there is nothing to go on (no account with this phone).
    public static function statusFromProfile(?NikahProfile $profile, bool $hasAccount): ?string
    {
        // Owner, 21 Nov 2026: verified profile -> Verified; any profile not
        // verified yet -> Profile · Payment Pending; account only -> Account
        // Created.
        if ($profile) {
            return $profile->verification_status === 'verified' ? 'verified' : 'pending_payment';
        }

        return $hasAccount ? 'account_registered' : null;
    }

    // Status for a lead that has just been linked to a Nikah profile (or
    // registered by staff): whatever the profile says, never Closed by
    // accident.
    public static function statusForLinkedProfile(?int $profileId): string
    {
        return self::statusFromProfile($profileId ? NikahProfile::find($profileId) : null, true) ?? 'pending_payment';
    }

    // Moves the lead to $status if the system is allowed to (see
    // AUTO_FROM_STATUSES) and logs it on the lead's timeline.
    public function applyAutoStatus(?string $status): bool
    {
        if (!self::canAutoMove($this->status, $status)) {
            return false;
        }
        $from = $this->status;
        $this->forceFill(['status' => $status, 'status_changed_at' => now()])->saveQuietly();
        // saveQuietly() skips the hooks, so the status history is written here.
        if ($from !== $status) {
            $this->recordStatusChange($from, $this->assigned_to);
        }
        MatchmakingTimelineEvent::log($this, $this->nikahProfile, 'status_changed', 'Status changed automatically to ' . self::statusLabel($status) . '.');
        // saveQuietly() skips the saved() hook below, so report here too.
        $this->reportStageToMeta();

        return true;
    }

    // closed_by / previous_assigned_to exist (migration of 31 Dec 2026 ran).
    private static ?bool $tracksClosers = null;

    public static function tracksClosers(): bool
    {
        return self::$tracksClosers ??= (bool) rescue(fn () => \Illuminate\Support\Facades\Schema::hasColumn('leads', 'closed_by'), false, false);
    }

    // One row of the status history (29 Dec 2026, App\Support\NcStats).
    public function recordStatusChange(?string $from, $holder): void
    {
        rescue(fn () => LeadStatusChange::create([
            'lead_id' => $this->id,
            'from_status' => $from,
            'to_status' => $this->status ?? 'new',
            'assigned_to' => $holder,
            'changed_by' => auth()->id(),
            'changed_at' => now(),
        ]), null, true);
    }

    // Leads that belong to this profile: linked directly, or same phone as
    // the profile owner's account.
    public static function forProfile(NikahProfile $profile)
    {
        $key = self::phoneKey($profile->user?->phone);

        return self::where(function ($q) use ($profile, $key) {
            $q->where('nikah_profile_id', $profile->id);
            if ($key) {
                // Phone matches only for Nikah leads: a Quran or challenge lead
                // with the same number is not about this profile (5 Dec 2026).
                $q->orWhere(fn ($qq) => $qq->whereNull('nikah_profile_id')->where('interest', 'nikah')->where('phone', 'like', '%' . $key));
            }
        })->get();
    }

    // Owner, 25 Dec 2026 ("Duplicate lead na bane"): when a member registers a
    // profile with the phone of an office lead, that lead is joined to the
    // profile, so the app's counselor flow and the commission find the
    // office's lead instead of making a second one. The oldest open lead
    // wins, one that a counselor already holds first.
    public static function linkProfile(NikahProfile $profile): ?self
    {
        $linked = self::where('nikah_profile_id', $profile->id)->orderBy('id')->first();
        if ($linked) {
            return $linked;
        }

        $key = self::phoneKey($profile->user?->phone);
        if (! $key) {
            return null;
        }

        $lead = self::whereNull('nikah_profile_id')
            ->where('interest', 'nikah')
            ->where('phone', 'like', '%' . $key)
            ->whereNotIn('status', \App\Support\LeadGuard::CLOSING_STATUSES)
            ->orderByRaw('assigned_to IS NULL')
            ->orderBy('id')
            ->first();
        if (! $lead) {
            return null;
        }

        $lead->forceFill(['nikah_profile_id' => $profile->id])->saveQuietly();
        MatchmakingTimelineEvent::log($lead, $profile, 'profile_linked', 'Joined to ' . ($profile->user?->name ?? 'the member') . "'s Nikah profile (same phone number).");

        return $lead;
    }

    public static function syncForProfile(NikahProfile $profile): void
    {
        self::linkProfile($profile) ?? self::createForSelfMadeProfile($profile);
        $status = self::statusFromProfile($profile, true);
        foreach (self::forProfile($profile) as $lead) {
            $lead->applyAutoStatus($status);
        }
    }

    // Owner, 29 Dec 2026 ("is lead ko find karta hon... na koi NC assigned or
    // status"): a member who makes their own Nikah profile on the app or the
    // website gets an unassigned lead, so the office sees them in Admin >
    // Leads and can give them a counselor. Staff-made profiles (created_by)
    // get their lead from the wizard. One lead per person: a lead with the
    // same phone or email is used instead of a new one.
    public static function createForSelfMadeProfile(NikahProfile $profile, bool $dryRun = false): ?self
    {
        if ($profile->created_by || $profile->is_demo) {
            return null;
        }
        if ($linked = self::where('nikah_profile_id', $profile->id)->orderBy('id')->first()) {
            return $linked;
        }

        $user = $profile->user;
        if (! $user || (! self::phoneKey($user->phone) && ! filled($user->email))) {
            return null;
        }

        $existing = \App\Support\LeadDuplicates::find($user->phone, $user->email);
        if ($existing) {
            // A Nikah lead with this email (the phone case is linkProfile's)
            // and no profile yet is this member's.
            if (! $existing->nikah_profile_id && $existing->interest === 'nikah'
                && ! in_array($existing->status, \App\Support\LeadGuard::CLOSING_STATUSES, true)) {
                if (! $dryRun) {
                    $existing->forceFill(['nikah_profile_id' => $profile->id])->saveQuietly();
                    MatchmakingTimelineEvent::log($existing, $profile, 'profile_linked', 'Joined to ' . ($user->name ?? 'the member') . "'s Nikah profile (same email).");
                }

                return $existing;
            }

            return null; // the person already has a lead
        }

        if ($dryRun) {
            return new self(['name' => $user->name, 'phone' => $user->phone]);
        }

        $lead = self::create([
            'name' => $user->name ?: 'Member',
            'phone' => $user->phone,
            'email' => $user->email,
            'gender' => $user->gender,
            'city' => $profile->city ?: $user->city,
            'looking_for' => 'self',
            'interest' => 'nikah',
            'source' => 'website',
            'origin' => self::SELF_PROFILE_ORIGIN,
            'status' => self::statusFromProfile($profile, true),
            'nikah_profile_id' => $profile->id,
            'created_by' => $user->id,
            'notes' => now()->format('d M Y') . ": Made their own Nikah profile #{$profile->id} on the app or website (no counselor yet).",
        ]);
        MatchmakingTimelineEvent::log($lead, $profile, 'profile_linked', 'Lead made from ' . ($user->name ?? 'the member') . "'s own Nikah profile #{$profile->id}.");

        return $lead;
    }

    // An own-profile lead nobody holds yet (no counselor).
    public function isWaitingSelfMade(): bool
    {
        return $this->origin === self::SELF_PROFILE_ORIGIN && ! $this->assigned_to;
    }

    // A new lead for the same person (Facebook form, office, counselor) takes
    // the waiting own-profile lead's Nikah profile and history; that lead goes.
    // One lead per person stays true.
    public static function absorbSelfMadeInto(self $lead): void
    {
        if ($lead->origin === self::SELF_PROFILE_ORIGIN) {
            return;
        }
        $key = $lead->phone_key ?: self::phoneKey($lead->phone);
        $mail = \App\Support\LeadDuplicates::emailKey($lead->email);
        if (! $key && ! $mail) {
            return;
        }
        $auto = self::where('origin', self::SELF_PROFILE_ORIGIN)->whereNull('assigned_to')->where('id', '!=', $lead->id)
            ->where(function ($q) use ($key, $mail) {
                if ($key) {
                    $q->orWhere('phone_key', $key);
                }
                if ($mail) {
                    $q->orWhereRaw('LOWER(TRIM(email)) = ?', [$mail]);
                }
            })->orderBy('id')->first();
        if (! $auto || ($lead->nikah_profile_id && (int) $lead->nikah_profile_id !== (int) $auto->nikah_profile_id)) {
            return;
        }

        self::retire($auto, $lead);
    }

    // Before a lead is joined to this profile: a waiting own-profile lead on
    // it gives way (the wizard's "already linked to another client" check).
    public static function releaseSelfMadeFor(NikahProfile $profile, self $keep): void
    {
        foreach (self::where('nikah_profile_id', $profile->id)->where('id', '!=', $keep->id)->get() as $auto) {
            if ($auto->isWaitingSelfMade()) {
                self::retire($auto, $keep);
            }
        }
    }

    private static function retire(self $auto, self $keep): void
    {
        $profileId = $auto->nikah_profile_id;
        MatchmakingTimelineEvent::where('lead_id', $auto->id)->update(['lead_id' => $keep->id]);
        $auto->delete();
        if ($profileId && ! $keep->nikah_profile_id) {
            $keep->forceFill(['nikah_profile_id' => $profileId])->saveQuietly();
            $keep->applyAutoStatus(self::statusForLinkedProfile((int) $profileId));
        }
    }

    // Owner (21 Nov 2026): a counselor who is rejected, withdraws, or gets
    // deactivated immediately frees every lead they're holding back into
    // the unassigned pool, so admin/lead-manager can hand them to someone
    // still active — nothing should sit stuck on a counselor who can no
    // longer work it. Safe to do unconditionally for ALL their leads
    // (including already Matched/Closed ones): commission keeps its own
    // matchmaker_id snapshot (see RecordsCommission), so this never touches
    // money already earned — it just clears the live assignment.
    public static function unassignAllFor(int $userId, string $reason): int
    {
        $leads = self::where('assigned_to', $userId)->get();
        foreach ($leads as $lead) {
            $lead->update(['assigned_to' => null]);
            MatchmakingTimelineEvent::log($lead, $lead->nikahProfile, 'status_changed', $reason);
        }

        return $leads->count();
    }

    public static function syncForUser(User $user): void
    {
        $key = self::phoneKey($user->phone);
        if (!$key) {
            return;
        }
        self::joinSelfMadeByPhone($user);
        $profile = $user->nikahProfile ?? null;
        $status = self::statusFromProfile($profile, true);
        foreach (self::whereNull('nikah_profile_id')->where('interest', 'nikah')->where('phone', 'like', '%' . $key)->get() as $lead) {
            $lead->applyAutoStatus($status);
        }
    }

    // Owner, 2 Jan 2027 (lead #2885 next to #2557): a member who made their
    // profile before their account had a phone got a waiting own-profile lead
    // with no phone. When the phone arrives, the office lead with that phone
    // takes the profile and the waiting lead goes (one lead per person);
    // without an office lead the waiting lead just gets the phone.
    public static function joinSelfMadeByPhone(User $user, bool $dryRun = false): ?self
    {
        $key = self::phoneKey($user->phone);
        $profileId = $key ? NikahProfile::where('user_id', $user->id)->value('id') : null;
        if (! $profileId) {
            return null;
        }
        $auto = self::where('origin', self::SELF_PROFILE_ORIGIN)->whereNull('assigned_to')
            ->where('nikah_profile_id', $profileId)->orderBy('id')->first();
        if (! $auto) {
            return null;
        }

        $office = self::where('phone_key', $key)->where('id', '!=', $auto->id)
            ->where('interest', 'nikah')->whereNull('nikah_profile_id')
            ->whereNotIn('status', \App\Support\LeadGuard::CLOSING_STATUSES)
            ->orderByRaw('assigned_to IS NULL')->orderBy('id')->first();

        if ($dryRun) {
            return $office;
        }
        if ($office) {
            MatchmakingTimelineEvent::log($office, NikahProfile::find($profileId), 'profile_linked', "Joined to the member's Nikah profile #{$profileId} (their account got this phone number); own-profile lead #{$auto->id} removed.");
            self::retire($auto, $office);

            return $office;
        }
        if (! $auto->phone) {
            $auto->forceFill(['phone' => $user->phone])->save();
        }

        return null;
    }

    // Found live (21 Nov 2026) auditing the leads stats fix: syncForProfile()/
    // syncForUser() above only ever fire from a User/NikahProfile-side model
    // event — so a lead created AFTER its matching account/profile already
    // existed (a WhatsApp lead manually logged for someone who'd already
    // registered themselves, an imported lead, etc.) stayed stuck at
    // whatever status it was created with until something changed on the
    // account side again. Checking once right at creation closes that gap
    // for every Lead::create() call site at once, rather than patching the
    // 7 separate places a lead gets created.
    // LeadGuard::everHeld() per user, for this request only (not a column).
    public array $heldByCache = [];

    protected static function booted(): void
    {
        // Admin sidebar badges are cached for 30s; a change here shows at once.
        static::saved(fn () => \App\Support\AdminBadges::flush());
        static::deleted(fn () => \App\Support\AdminBadges::flush());
        static::deleted(fn (Lead $lead) => LeadCloseRequest::where('lead_id', $lead->id)->delete());
        static::deleted(fn (Lead $lead) => LeadReopenRequest::where('lead_id', $lead->id)->delete());

        static::creating(function (Lead $lead) {
            $lead->interest ??= 'nikah';
            $lead->origin ??= self::detectOrigin();
        });

        static::created(function (Lead $lead) {
            // Created without a status (e.g. a member hiring a counselor from
            // the app): the column defaults to 'new' in the database, but the
            // in-memory model has no status — which skipped this sync and left
            // such leads at New even with a verified profile (30 Nov 2026).
            $lead->status ??= 'new';
            // First row of the status history, before any automatic move below.
            $lead->recordStatusChange(null, $lead->assigned_to);
            // Statuses follow the Nikah account/profile, so only Nikah leads.
            if (($lead->interest ?? 'nikah') !== 'nikah' || !in_array($lead->status, self::AUTO_FROM_STATUSES, true)) {
                return;
            }

            $profile = $lead->nikah_profile_id ? NikahProfile::find($lead->nikah_profile_id) : null;
            // Defaults to whether nikah_profile_id itself resolved — NOT to
            // true — so a lead with neither a profile nor a phone to check
            // (nothing to go on at all) correctly falls through to
            // statusFromProfile(null, false), which returns null (no
            // opinion), rather than being wrongly guessed as
            // 'account_registered'.
            $hasAccount = (bool) $profile;
            if (!$profile && $lead->phone) {
                $key = self::phoneKey($lead->phone);
                $user = $key ? User::where('phone', 'like', '%' . $key)->first() : null;
                $profile = $user?->nikahProfile;
                $hasAccount = (bool) $user;
            }

            $lead->applyAutoStatus(self::statusFromProfile($profile, $hasAccount));
        });

        // A Facebook lead-form lead whose status (or Meta lead id) changed:
        // tell Meta which stage it reached. Runs after created() above, so a
        // lead added with its Meta id reports its stage straight away.
        // Owner, 24 Dec 2026: a lead set to Closed / Not Interested / Wrong
        // Number / Verified has no next call, so its follow-up date goes
        // away and it drops out of every "Calls Due" counter, whichever
        // screen (admin, NC web, NC app, profile sync) changed the status.
        static::saving(function (Lead $lead) {
            // Smart search (29 Dec 2026): the last 10 digits of the phone, indexed,
            // so 0300-1234567, +92 300 1234567 and 3001234567 all find the lead.
            if ($lead->isDirty('phone') || ($lead->phone && ! $lead->phone_key)) {
                $lead->phone_key = self::phoneKey($lead->phone);
            }
            // Owner, 2 Jan 2027: one name per city in the filter, whichever
            // screen, form or app wrote it ("Dear Ghazi Khan", "Dgkhan").
            if ($lead->isDirty('city') && filled($lead->city)) {
                [$city, $area] = self::cityAndArea($lead->city);
                $lead->city = $city;
                $lead->notes = self::notesWithArea($lead->notes, $area);
            }
            if (in_array($lead->status, self::NO_FOLLOW_UP_STATUSES, true)) {
                $lead->next_follow_up_at = null;
            }
            // A new stage starts a fresh set of 3 follow-ups (LeadGuard).
            if ($lead->isDirty('status') && in_array($lead->status, \App\Support\LeadGuard::PROGRESS_STATUSES, true)) {
                $lead->follow_up_count = 0;
            }
            // Owner, 27 Dec 2026: a closed lead (Closed / Not Interested / Wrong
            // Number) leaves the counselor's list on the website and the NC app:
            // it goes back to unassigned. The timeline keeps who held it
            // (assignment_changed below), the close request keeps who asked.
            if ($lead->exists && $lead->isDirty('status') && \App\Support\LeadGuard::isClosing($lead->status) && $lead->assigned_to) {
                $lead->assigned_to = null;
            }
            // Owner, 31 Dec 2026: who held it last (shown when nobody has it
            // now), and who closed it (only a plain counselor's close goes to
            // the No WhatsApp queue; LeadGuard::approve() passes the requester).
            if (! self::tracksClosers()) {
                // Columns not there yet (code deployed before the migration).
            } elseif ($lead->exists && $lead->isDirty('assigned_to') && $lead->getOriginal('assigned_to')) {
                $lead->previous_assigned_to = (int) $lead->getOriginal('assigned_to');
            }
            if (self::tracksClosers() && $lead->isDirty('status')) {
                if (! \App\Support\LeadGuard::isClosing($lead->status)) {
                    $lead->closed_by = null;
                } elseif (! $lead->isDirty('closed_by')) {
                    $lead->closed_by = auth()->id();
                }
            }
            // Owner, 28 Dec 2026: "Aaj mili" / "Aaj badli" on the counselor's
            // list, and the day summary (App\Support\NcDaySummary).
            if ($lead->assigned_to && $lead->isDirty('assigned_to')) {
                $lead->assigned_at = now();
            }
            if ($lead->exists && $lead->isDirty('status')) {
                $lead->status_changed_at = now();
            }
        });

        // Status history for the NC dashboard's per-period counts (29 Dec 2026):
        // who held the lead when it changed (a closed lead loses its counselor
        // in this same save, so the one before counts).
        // (created / updated, not saved: wasRecentlyCreated stays true on the
        // same model for later saves in the request.)
        static::updated(function (Lead $lead) {
            if ($lead->wasChanged('status')) {
                $lead->recordStatusChange($lead->getOriginal('status'), $lead->getOriginal('assigned_to') ?? $lead->assigned_to);
            }
        });

        // A counselor set the next call: counted in their day summary.
        $followUpSet = function (Lead $lead, bool $created) {
            $user = auth()->user();
            $set = $created ? (bool) $lead->next_follow_up_at : ($lead->wasChanged('next_follow_up_at') && $lead->next_follow_up_at);
            if ($set && $user && \App\Support\NcWork::isCounselor($user)) {
                NcActivityEvent::record($user->id, 'follow_up_set', $lead->id, ['for' => $lead->next_follow_up_at?->toDateString()]);
            }
        };
        static::created(fn (Lead $lead) => $followUpSet($lead, true));
        // A real lead for someone with a waiting own-profile lead takes it over.
        static::created(fn (Lead $lead) => rescue(fn () => self::absorbSelfMadeInto($lead), null, true));
        static::updated(fn (Lead $lead) => $followUpSet($lead, false));

        static::saved(function (Lead $lead) {
            if ($lead->meta_lead_id && ($lead->wasRecentlyCreated || $lead->wasChanged(['status', 'meta_lead_id']))) {
                $lead->reportStageToMeta();
            }
        });

        // Owner, 25 Dec 2026: every change of counselor is on the timeline,
        // from every screen (single edit, bulk assign, app), with who did it.
        // LeadGuard::trusted() reads it: someone who once held the lead stays
        // "own lead" for them, so they can't hand it on and then close it.
        static::updated(function (Lead $lead) {
            if (!$lead->wasChanged('assigned_to')) {
                return;
            }
            $from = $lead->getOriginal('assigned_to');
            $to = $lead->assigned_to;
            $names = User::whereIn('id', array_filter([$from, $to]))->pluck('name', 'id');
            MatchmakingTimelineEvent::log($lead, null, 'assignment_changed',
                'Counselor changed from ' . ($names[$from] ?? 'nobody') . ' to ' . ($names[$to] ?? 'nobody') . ' by ' . (auth()->user()?->name ?? 'the system') . '.',
                ['from' => $from ? (int) $from : null, 'to' => $to ? (int) $to : null, 'by' => auth()->id()]);
        });
    }

    // Lead status => the stage name Meta sees (Conversions API for CRM).
    // The first stage, "Lead", is the form submission itself. Statuses not
    // listed here (Follow-up, No WhatsApp, Closed) send nothing new.
    public const META_CRM_STAGES = [
        'new' => 'Lead',
        'reached' => 'Contacted',
        'account_registered' => 'Account Created',
        'pending_payment' => 'Profile Created',
        'verified' => 'Verified',
        'not_interested' => 'Disqualified',
        'number_not_valid' => 'Disqualified',
    ];

    // Sends the "Lead" stage (once) and the stage of the current status
    // (once each) to Meta. A no-op for leads without a Meta lead id, and
    // never throws: the status change itself must always go through.
    public function reportStageToMeta(): void
    {
        if (! $this->meta_lead_id) {
            return;
        }

        try {
            $sent = (array) ($this->meta_crm_sent ?? []);
            $stages = array_unique(array_filter(['Lead', self::META_CRM_STAGES[$this->status] ?? null]));
            $changed = false;
            foreach ($stages as $stage) {
                if (isset($sent[$stage])) {
                    continue;
                }
                if (app(MetaConversionsApi::class)->sendLeadStage($this, $stage)) {
                    $sent[$stage] = now()->toDateTimeString();
                    $changed = true;
                }
            }
            if ($changed) {
                $this->forceFill(['meta_crm_sent' => $sent])->saveQuietly();
            }
        } catch (\Throwable $e) {
            Log::warning('Lead ' . $this->id . ': Meta CRM stage not sent — ' . $e->getMessage());
        }
    }

    protected function casts(): array
    {
        return [
            'next_follow_up_at' => 'date',
            'package_price' => 'decimal:2',
            'package_started_at' => 'date',
            'package_expires_at' => 'date',
            'account_setup_skipped_at' => 'datetime',
            'assigned_at' => 'datetime',
            'status_changed_at' => 'datetime',
            // Without these, PDO hands back these foreign keys as PHP
            // strings, which json_encode then quotes — the NC mobile app's
            // `as int?` cast on nikah_profile_id (Api\V1\Matchmaker\
            // ClientController::listPayload()) crashed on exactly this,
            // caught live via `flutter run` on a real device. Same latent
            // bug on nikah_package_id (detailPayload() / NikahHireCounselor
            // Controller), fixed before it got the chance to do the same.
            'nikah_profile_id' => 'integer',
            'nikah_package_id' => 'integer',
            'meta_crm_sent' => 'array',
        ];
    }

    public function assignedTo()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    // Who held it last (owner, 31 Dec 2026), shown when nobody has it now.
    public function previousAssignee()
    {
        return $this->belongsTo(User::class, 'previous_assigned_to');
    }

    // "Unassigned · was Ali" on the lead lists.
    public function holderLabel(string $none = 'Unassigned'): string
    {
        if ($this->assignedTo) {
            return $this->assignedTo->name;
        }
        $was = self::tracksClosers() ? $this->previousAssignee?->name : null;

        return $was ? $none . ' · was ' . $was : $none;
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function nikahProfile()
    {
        return $this->belongsTo(NikahProfile::class);
    }

    public function nikahPackage()
    {
        return $this->belongsTo(NikahPackage::class);
    }

    // The package a client selected on their own progress link and
    // submitted payment proof for — not yet active. Admin confirming it
    // (Admin\LeadController::confirmPackagePayment()) is what actually
    // copies this into nikah_package_id and fires commission; nothing
    // about a client's own claim activates the package on its own.
    public function pendingPackage()
    {
        return $this->belongsTo(NikahPackage::class, 'pending_package_id');
    }

    public function shortlistItems()
    {
        return $this->hasMany(LeadShortlistItem::class);
    }

    // A counselor's requests to close this lead (App\Support\LeadGuard).
    public function closeRequests()
    {
        return $this->hasMany(LeadCloseRequest::class)->latest('id');
    }

    public function latestCloseRequest()
    {
        return $this->hasOne(LeadCloseRequest::class)->latestOfMany();
    }

    // The request the counselor should still see: open, or decided in the
    // last 14 days (so a rejection note reaches them).
    public function visibleCloseRequest(): ?LeadCloseRequest
    {
        $request = $this->latestCloseRequest;
        if (!$request || $request->state === 'cancelled') {
            return null;
        }

        return $request->state === 'pending' || $request->reviewed_at?->gt(now()->subDays(14)) ? $request : null;
    }

    public function timelineEvents()
    {
        return $this->hasMany(MatchmakingTimelineEvent::class)->latest('created_at');
    }

    public function requirement()
    {
        return $this->hasOne(MatchmakingRequirement::class);
    }

    public function proposalBatches()
    {
        return $this->hasMany(ProposalBatch::class)->latest('id');
    }

    public function consents()
    {
        return $this->hasMany(MatchmakingConsent::class)->latest('granted_at');
    }

    public function consentRequests()
    {
        return $this->hasMany(MatchmakingConsentRequest::class)->latest('requested_at');
    }

    public function clientMessages()
    {
        return $this->hasMany(LeadClientMessage::class)->orderBy('created_at');
    }

    public function hasActiveConsent(string $type): bool
    {
        return $this->consents()->active()->where('consent_type', $type)->exists();
    }

    // Only proposals that actually went out count against the package's
    // cap — a matchmaker can freely draft and swap candidates before
    // sending without burning allowance.
    public function proposalsSentCount(): int
    {
        return MatchProposal::whereHas('batch', fn ($q) => $q->where('lead_id', $this->id))
            ->whereNotNull('sent_at')
            ->count();
    }

    // Null means "no cap" — either no package assigned, or the package
    // itself has no proposal_limit (e.g. Verified, which isn't a
    // matchmaking package at all).
    public function remainingProposalAllowance(): ?int
    {
        if (!$this->nikah_package_id || !$this->nikahPackage || $this->nikahPackage->proposal_limit === null) {
            return null;
        }

        return max(0, $this->nikahPackage->proposal_limit - $this->proposalsSentCount());
    }

    public function packageExpired(): bool
    {
        return $this->package_expires_at !== null && $this->package_expires_at->isPast();
    }

    public function isConverted(): bool
    {
        return $this->nikah_profile_id !== null;
    }

    // How well a candidate fits THIS client's stated Requirements — must_have
    // items count 3x, preferred 2x, flexible 1x toward the percentage.
    // 'level' is null (not 'low') when there's nothing to judge by — no
    // Requirement saved yet, or every item is a type nothing can be
    // compared against (see MatchmakingRequirementItem::matchesCandidate) —
    // so the UI can tell "no data" apart from "genuinely a weak match".
    public function matchScoreWith(NikahProfile $candidate): array
    {
        $weights = ['must_have' => 3, 'preferred' => 2, 'flexible' => 1];
        $total = 0;
        $score = 0;
        $considered = 0;
        // Per-requirement detail the mobile app shows under a "why this %?"
        // tap — without this, the percentage was a number with no way to
        // see which of the client's actual requirements it came from.
        $breakdown = [];

        foreach ($this->requirement?->items ?? [] as $item) {
            $matched = $item->matchesCandidate($candidate);
            if ($matched === null) {
                continue;
            }

            $weight = $weights[$item->priority] ?? 1;
            $total += $weight;
            $considered++;
            if ($matched) {
                $score += $weight;
            }

            $breakdown[] = [
                'type' => $item->requirement_type,
                'label' => MatchmakingRequirementItem::TYPES[$item->requirement_type] ?? $item->requirement_type,
                'value' => $item->requirement_value,
                'priority' => $item->priority,
                'matched' => $matched,
            ];
        }

        if ($total === 0) {
            return ['level' => null, 'percentage' => 0, 'considered' => 0, 'breakdown' => []];
        }

        $percentage = (int) round(($score / $total) * 100);

        return [
            'level' => $percentage >= 75 ? 'high' : ($percentage >= 40 ? 'medium' : 'low'),
            'percentage' => $percentage,
            'considered' => $considered,
            'breakdown' => $breakdown,
        ];
    }

    // Single source of truth for "what's this client's next step" — shows
    // the counselor/admin exactly where a client is stuck, without having
    // to reverse-engineer it from the raw timeline log. Previously also
    // rendered the now-retired public /p/{lead} progress link; kept as-is
    // for the counselor/admin dashboards, which still use it independently.
    // Priority order: registration -> documents -> package/payment ->
    // consent -> optional PIN setup -> proposals -> waiting on a sent
    // interest's response.
    public function progressQueue(): \Illuminate\Support\Collection
    {
        $queue = collect();

        if (!$this->nikahProfile) {
            $queue->push(['type' => 'registration', 'data' => null]);

            return $queue;
        }

        // CNIC photo upload is retired project-wide — the number is the
        // only thing this stage still waits on.
        if (empty($this->nikahProfile->cnic_number)) {
            $queue->push(['type' => 'documents', 'data' => null]);
        }

        if (!$this->nikah_package_id) {
            if (in_array($this->package_payment_status, [null, 'rejected'], true)) {
                $queue->push(['type' => 'package', 'data' => null]);
            } elseif ($this->package_payment_status === 'submitted') {
                $queue->push(['type' => 'package_pending', 'data' => null]);
            }
        }

        foreach ($this->consentRequests->where('status', 'pending') as $consentRequest) {
            $queue->push(['type' => 'consent', 'data' => $consentRequest]);
        }

        $linkedAccount = $this->nikahProfile?->user ?: User::where('phone', $this->phone)->first();
        if (!$this->account_setup_skipped_at && !$linkedAccount?->pin) {
            $queue->push(['type' => 'account_setup', 'data' => null]);
        }

        foreach ($this->proposalBatches->where('status', '!=', 'draft') as $batch) {
            $pending = $batch->proposals->whereNull('response');
            if ($pending->isNotEmpty()) {
                $queue->push(['type' => 'proposal_batch', 'data' => $batch, 'pending' => $pending]);
            }
        }

        if ($queue->isEmpty()) {
            $pendingSentInterest = NikahInterest::where('sender_profile_id', $this->nikahProfile->id)
                ->where('status', 'pending')
                ->latest()
                ->first();

            if ($pendingSentInterest) {
                $queue->push(['type' => 'interest_pending', 'data' => $pendingSentInterest]);
            }
        }

        return $queue;
    }

    public function isMatched(): bool
    {
        if (!$this->nikahProfile) {
            return false;
        }

        return NikahInterest::where('status', 'accepted')
            ->where(function ($q) {
                $q->where('sender_profile_id', $this->nikahProfile->id)
                    ->orWhere('receiver_profile_id', $this->nikahProfile->id);
            })->exists();
    }

    // Short, human label for whatever progressQueue() says is current —
    // this is what a counselor/admin actually reads at a glance.
    public function progressStageLabel(): string
    {
        if ($this->isMatched()) {
            return '🎉 Matched';
        }

        $current = $this->progressQueue()->first();

        if (!$current) {
            return 'All caught up';
        }

        return match ($current['type']) {
            'registration' => 'Awaiting client registration',
            'documents' => 'Awaiting document upload',
            'package' => 'Awaiting package selection & payment',
            'package_pending' => 'Payment submitted — awaiting admin review',
            'consent' => 'Awaiting consent response',
            'account_setup' => 'Awaiting optional PIN setup',
            'proposal_batch' => 'Awaiting response to a proposal',
            'interest_pending' => 'Waiting on the other side to respond',
            default => 'In progress',
        };
    }
}
