<?php

namespace App\Models;

use App\Services\FamilyAccounts;
use App\Support\NikahOptions;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class NikahProfile extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'created_by',
        'public_token',
        'age',
        'date_of_birth',
        'height',
        'marital_status',
        'has_children',
        'children_count',
        'living_situation',
        'open_to_polygamy',
        'sect',
        'caste',
        'prayer_frequency',
        'hijab_or_beard',
        'smokes',
        'diet',
        'education',
        'profession',
        'city',
        'address',
        'state',
        'country',
        'ethnicity',
        'language',
        'family_type',
        'guardian_name',
        'guardian_contact',
        'guardian_relation',
        'about',
        'expectations',
        'photo',
        'allow_photo_sharing',
        'cnic_number',
        'cnic_front_image',
        'cnic_back_image',
        'verification_status',
        'registration_conversion_sent_at',
        'matchmaking_opt_in_at',
        'is_demo',
        'rejection_reason',
        'visibility',
        'is_active',
        'suspended_at',
        'suspension_reason',
        'guardian_verified_at',
        'last_active_at',
        'payment_status',
        'payment_amount',
        'payment_method',
        'payment_reference',
        'payment_screenshot',
        'payment_rejection_reason',
        'payment_confirmed_at',
        'payment_conversion_sent_at',
        'payment_conversion_browser_at',
        'meta_attribution',
        'payment_deadline_at',
        'payment_deadline_passed_at',
        'payment_deadline_extensions_used',
        'fee_waived',
        'fee_waived_by',
        'fee_waived_reason',
        'pref_min_age',
        'pref_max_age',
        'pref_city',
        'pref_sect',
        'pref_education',
        'pref_marital_status',
        'pref_income',
        'pref_other',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            // Uncast integer columns come back as strings from PDO on
            // production (confirmed real for this app — see the
            // project-wide (int)-cast fix for the same class of bug in
            // NikahInterestController etc.). The mobile app's NikahProfile.
            // fromJson() does a strict `as int` on these, which threw and
            // sent the whole Nikah tab to a generic error screen.
            'age' => 'integer',
            'pref_min_age' => 'integer',
            'pref_max_age' => 'integer',
            'children_count' => 'integer',
            'payment_deadline_extensions_used' => 'integer',
            'date_of_birth' => 'date',
            'has_children' => 'boolean',
            'open_to_polygamy' => 'boolean',
            'allow_photo_sharing' => 'boolean',
            'is_active' => 'boolean',
            'is_demo' => 'boolean',
            'new_match_notified_at' => 'datetime',
            'suspended_at' => 'datetime',
            'matchmaking_opt_in_at' => 'datetime',
            'guardian_verified_at' => 'datetime',
            'last_active_at' => 'datetime',
            'payment_confirmed_at' => 'datetime',
            'payment_submitted_at' => 'datetime',
            'interest_blocked_until' => 'datetime',
            'payment_submitted_by' => 'integer',
            'csr_checked_by' => 'integer',
            'csr_checked_at' => 'datetime',
            'payment_conversion_sent_at' => 'datetime',
            'payment_conversion_browser_at' => 'datetime',
            'meta_attribution' => 'array',
            'registration_conversion_sent_at' => 'datetime',
            'payment_deadline_at' => 'datetime',
            'payment_deadline_passed_at' => 'datetime',
            'fee_waived' => 'boolean',
        ];
    }

    public function feeWaivedBy()
    {
        return $this->belongsTo(User::class, 'fee_waived_by');
    }

    // Admin-configurable Nikah verification pricing (Settings > Payment) —
    // a site-wide on/off switch, plus marital-status-targeted discounts
    // (e.g. widows/divorcees at 100% off / fully free, or any partial
    // percentage) on top of it. Static so it can be called before a
    // profile row exists yet (wizard finalize/store, where only the
    // validated marital_status string is on hand). This is the single
    // source of truth for the fee — every place that used to read
    // setting('nikah_verification_fee') directly goes through here instead,
    // so the site-wide switch and the discount rule both apply everywhere
    // consistently (creation-time amount, live display, and the payment
    // page) rather than needing separate checks scattered per call site.
    public static function feeForMaritalStatus(?string $maritalStatus, ?string $gender = null, ?string $city = null): float
    {
        if (! setting('nikah_payment_required', true)) {
            return 0.0;
        }

        $baseFee = (float) setting('nikah_verification_fee', config('services.nikah.verification_fee'));
        $percent = (float) setting('nikah_discount_percent', 0);

        if (! $maritalStatus || $percent <= 0) {
            return $baseFee;
        }

        $discountStatuses = array_filter(explode(',', (string) setting('nikah_discount_marital_statuses', '')));

        if (! in_array($maritalStatus, $discountStatuses, true)) {
            return $baseFee;
        }

        // Optional extra filters on top of marital status — e.g. a widow/
        // divorcee discount meant only for women, or only for members in a
        // specific set of cities. An empty setting (the default, never
        // configured) means no restriction on that dimension at all, so
        // this stays fully backward-compatible with every deployment that
        // only ever set marital statuses.
        $discountGenders = array_filter(explode(',', (string) setting('nikah_discount_genders', '')));
        if ($discountGenders && (! $gender || ! in_array($gender, $discountGenders, true))) {
            return $baseFee;
        }

        // City names are free text (no fixed list — see the city field's
        // own validation), so this compares case-/whitespace-insensitively
        // rather than requiring an exact byte match against what the admin
        // typed in Settings.
        $discountCities = array_filter(array_map('trim', explode(',', (string) setting('nikah_discount_cities', ''))));
        if ($discountCities) {
            $normalizedCity = $city ? mb_strtolower(trim($city)) : null;
            $normalizedDiscountCities = array_map(fn ($c) => mb_strtolower($c), $discountCities);
            if (! $normalizedCity || ! in_array($normalizedCity, $normalizedDiscountCities, true)) {
                return $baseFee;
            }
        }

        return round($baseFee * (1 - min($percent, 100) / 100), 2);
    }

    public function applicableVerificationFee(): float
    {
        return static::feeForMaritalStatus($this->marital_status, $this->user?->gender, $this->city);
    }

    // Self-service only — a counselor/admin-created walk-in profile
    // (created_by set) is excluded, since the counselor usually collects
    // payment offline at their own pace, not within a fixed window. Also a
    // no-op when nothing is actually owed (fee waived / 100% discount) —
    // see applicableVerificationFee().
    public function startsPaymentDeadline(): bool
    {
        return $this->created_by === null && $this->applicableVerificationFee() > 0;
    }

    // Past this many self-service extensions, the member is pointed at
    // WhatsApp support instead of getting another automatic 7 days — a
    // profile can't sit unpaid and unverified in search forever just by
    // repeatedly clicking Extend.
    public const MAX_PAYMENT_DEADLINE_EXTENSIONS = 3;

    public function canExtendPaymentDeadline(): bool
    {
        return $this->payment_deadline_extensions_used < self::MAX_PAYMENT_DEADLINE_EXTENSIONS;
    }

    // Called once at creation (not counted as a use), and again
    // (self-service, no admin approval needed — see
    // SendNikahPaymentDeadlineReminders' own comment) when the member
    // clicks "Extend 7 Days" after an auto-pause, up to the cap above.
    public function extendPaymentDeadline(int $days = 7): void
    {
        $this->update([
            'payment_deadline_at' => now()->addDays($days),
            'payment_deadline_passed_at' => null,
            'is_active' => true,
            'payment_deadline_extensions_used' => $this->payment_deadline_extensions_used + 1,
        ]);
    }

    // Distinguishes "paused because the payment deadline passed" from the
    // member's own separate voluntary is_active toggle (NikahSafetyController
    // ::toggleActive()) — both end up with is_active=false, but only this
    // one should show the "Extend 7 Days" prompt instead of a plain
    // "you turned this off yourself" message.
    public function isPausedForNonPayment(): bool
    {
        return $this->payment_deadline_passed_at !== null;
    }

    // Whole days left before the 7-day window runs out and the profile
    // auto-pauses — null once there's no deadline to count down (no fee
    // owed, already paid, or already paused). Same rounding as
    // SendNikahPaymentDeadlineReminders' own daysRemaining so the in-app
    // banner and the daily reminder notification always agree.
    public function paymentDeadlineDaysRemaining(): ?int
    {
        if (! $this->payment_deadline_at || $this->payment_deadline_at->isPast()) {
            return null;
        }

        return max(1, (int) ceil(now()->diffInHours($this->payment_deadline_at) / 24));
    }

    // `age` (an integer column) stays the source browse/search filtering
    // queries directly against — recomputing it here whenever
    // date_of_birth changes means every existing age-based query keeps
    // working untouched while the actual input becomes a real, verifiable
    // birth date instead of a self-reported number.
    protected static function booted(): void
    {
        // Admin sidebar badges are cached for 30s; a change here shows at once.
        static::saved(fn () => \App\Support\AdminBadges::flush());
        static::deleted(fn () => \App\Support\AdminBadges::flush());

        // A son/daughter account's profile starts with the parent as the
        // guardian (name, phone, Father/Mother), editable in the wizard.
        static::creating(function (NikahProfile $profile) {
            // Every profile gets its share token, whichever screen made it
            // (a missing token broke the admin profile page; audit 25 Dec 2026).
            if (blank($profile->public_token)) {
                $profile->public_token = \Illuminate\Support\Str::random(32);
            }
            $user = $profile->user_id ? User::find($profile->user_id) : null;
            if (! $user?->guardian_user_id) {
                return;
            }
            foreach (app(FamilyAccounts::class)->guardianDefaults($user) as $field => $value) {
                if (blank($profile->{$field})) {
                    $profile->{$field} = $value;
                }
            }
        });

        static::saving(function (NikahProfile $profile) {
            if ($profile->isDirty('date_of_birth') && $profile->date_of_birth) {
                $profile->age = $profile->date_of_birth->age;
            }

            // Every way a fee receipt arrives (member app, website, NC app,
            // admin wizard) goes through here: remember who uploaded it and
            // a fingerprint of the picture (owner, 20 Dec 2026, anti-fraud).
            if ($profile->isDirty('payment_screenshot') && $profile->payment_screenshot) {
                $uploader = auth()->id();
                $profile->payment_submitted_by = ($uploader && (int) $uploader !== (int) $profile->user_id) ? $uploader : null;
                $profile->payment_submitted_at = now();
                $profile->payment_screenshot_hash = rescue(
                    fn () => hash('sha256', (string) Storage::disk('private')->get($profile->payment_screenshot)),
                    null,
                    false
                );
            }
        });

        // Keep the matching lead's status in step (owner, 12 Nov 2026):
        // profile made -> Profile Pending / Pending Payment, verified -> Verified.
        static::saved(function (NikahProfile $profile) {
            if ($profile->wasRecentlyCreated || $profile->wasChanged(['verification_status', 'payment_status', 'payment_amount'])) {
                try {
                    Lead::syncForProfile($profile);
                } catch (\Throwable $e) {
                    \Log::error('Lead status sync (profile '.$profile->id.') failed: '.$e->getMessage());
                }
            }

            // Owner, 22 Dec 2026: the first time a profile turns verified, tell
            // the members it suits (see NewProfileMatchNotifier). Marked first,
            // so it is announced once only, even if verified again later.
            if ($profile->verification_status === 'verified'
                && ($profile->wasRecentlyCreated || $profile->wasChanged('verification_status'))
                && ! $profile->is_demo && ! $profile->new_match_notified_at) {
                try {
                    $profile->forceFill(['new_match_notified_at' => now()])->saveQuietly();
                    \App\Jobs\NotifyMatchesOfVerifiedProfileJob::dispatch($profile->id)->afterCommit();
                } catch (\Throwable $e) {
                    \Log::error('New-match notification (profile '.$profile->id.') not queued: '.$e->getMessage());
                }
            }
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    // Null for a self-registered profile — set only when staff (admin or
    // matchmaker) entered it on the member's behalf via the walk-in
    // wizard. See Admin\NikahProfileWizardController::finalize().
    // Staff member who uploaded the fee receipt for the client (null when
    // the member uploaded it themselves).
    public function paymentSubmittedBy()
    {
        return $this->belongsTo(User::class, 'payment_submitted_by');
    }

    // Customer service (CR) who checked the receipt and profile (29 Dec 2026).
    public function csrCheckedBy()
    {
        return $this->belongsTo(User::class, 'csr_checked_by');
    }

    /**
     * Other profiles whose fee receipt has the same transaction ID or the very
     * same picture: admin is warned before confirming (owner, 20 Dec 2026).
     */
    public function duplicatePaymentProfiles()
    {
        $ref = trim((string) $this->payment_reference);
        $hash = $this->payment_screenshot_hash;
        if ($ref === '' && ! $hash) {
            return collect();
        }

        return static::where('id', '!=', $this->id)
            ->whereIn('payment_status', ['submitted', 'confirmed'])
            ->where(function ($q) use ($ref, $hash) {
                if ($ref !== '') {
                    $q->orWhereRaw('LOWER(TRIM(payment_reference)) = ?', [mb_strtolower($ref)]);
                }
                if ($hash) {
                    $q->orWhere('payment_screenshot_hash', $hash);
                }
            })
            ->get(['id', 'user_id', 'payment_reference', 'payment_status', 'payment_screenshot_hash']);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isWalkIn(): bool
    {
        return $this->created_by !== null;
    }

    public function sentInterests()
    {
        return $this->hasMany(NikahInterest::class, 'sender_profile_id');
    }

    public function receivedInterests()
    {
        return $this->hasMany(NikahInterest::class, 'receiver_profile_id');
    }

    // Four visibility tiers (see the migration that introduced them for the
    // reasoning): 'public' (browse + Google), 'members_only' (browse, not
    // Google), 'matchmaker_assisted' (hidden from member browse, still
    // findable by a matchmaker), 'confidential' (hidden from every browse/
    // search path — a matchmaker can only act on it if they already have
    // the exact profile, e.g. an existing linked client). The public
    // share-link teaser page (NikahProfileController::publicView) is a
    // deliberate, separate exception to all of this — see its own comment.

    // Is this profile visible in ORDINARY MEMBER search/browse? Verification
    // status is deliberately not part of this — Browse shows pending
    // profiles too (see NikahProfileController::browse()), so a profile
    // that appears in the list must also be reachable when clicked, or
    // it's a 404 trap.
    public function isSearchable(): bool
    {
        return $this->is_active
            && ! $this->isSuspended()
            && in_array($this->visibility, ['public', 'members_only'], true);
    }

    // Same gate as isSearchable(), except for viewing a profile's own page
    // (not the browse list) when the viewer already has a mutually accepted
    // interest with them. "Hidden from search" (is_active = false) is a
    // discoverability preference, not a safety action — pausing it
    // shouldn't retroactively 404 someone already talking to this profile.
    // Suspension and a non-public visibility tier still always block: those
    // are deliberate safety/privacy decisions, not just "don't show me to
    // new people".
    //
    // $sentMeInterest (owner, 14 Dec 2026): this profile itself sent the
    // viewer an interest that is still pending. Sending it is consent to be
    // looked at by that person, so a private or hidden sender still opens
    // for the receiver deciding on accept/decline.
    public function isViewableGivenAcceptedInterest(bool $hasAcceptedInterest, bool $sentMeInterest = false): bool
    {
        if ($this->isSuspended()) {
            return false;
        }
        $known = $hasAcceptedInterest || $sentMeInterest;
        if (! in_array($this->visibility, ['public', 'members_only'], true) && ! $known) {
            return false;
        }

        return $this->is_active || $known;
    }

    // Did this profile send $viewer an interest that is still waiting on them?
    public function sentPendingInterestTo(?NikahInterest $interest, ?NikahProfile $viewer): bool
    {
        return $interest && $viewer
            && (int) $interest->sender_profile_id === (int) $this->id
            && (int) $interest->receiver_profile_id === (int) $viewer->id
            && $interest->status === 'pending';
    }

    // Is this profile visible when a MATCHMAKER searches/browses (their own
    // Browse Profiles page, shortlist search, or compatibility suggestions)?
    // Everything except 'confidential' — a matchmaker can still be handed a
    // confidential profile directly (e.g. it's already linked to their
    // client), just never find it by searching.
    public function isVisibleToMatchmakers(): bool
    {
        return $this->is_active
            && ! $this->isSuspended()
            && $this->visibility !== 'confidential';
    }

    public function isConfidential(): bool
    {
        return $this->visibility === 'confidential';
    }

    // Query-level equivalents of the two helpers above, so every browse/
    // search entry point applies the same rule instead of each hand-rolling
    // its own where() (which is exactly how member-browse, matchmaker
    // shortlist-search, and matchmaker Browse Profiles drifted out of sync
    // with each other before these tiers existed).
    public function scopeMemberSearchable($query)
    {
        return $query->where('is_active', true)->whereNull('suspended_at')->whereIn('visibility', ['public', 'members_only']);
    }

    // Tightened (2026-10-25) to also require matchmaking_opt_in_at — before
    // this, any active/not-suspended/non-confidential profile was visible
    // to a matchmaker regardless of verification status, so a counselor
    // could browse/propose a profile that was still pending (or rejected)
    // review. Set by Admin\NikahVerificationController::approve() (cleared
    // on reject()), same place verification_status flips to 'verified'.
    public function scopeMatchmakerVisible($query)
    {
        return $query->where('is_active', true)->whereNull('suspended_at')->where('visibility', '!=', 'confidential')->whereNotNull('matchmaking_opt_in_at');
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    // Same gate Browse already enforces before letting a member view other
    // profiles at all — sending/accepting/declining an interest is a
    // further step than viewing, so it needs at least the same bar. Without
    // this, an unverified/unpaid profile could act on interests via a
    // direct API call even though the browse/view screens block them from
    // ever reaching that profile through the normal UI flow.
    public function canInteract(): bool
    {
        return $this->payment_status === 'confirmed' && $this->verification_status === 'verified';
    }

    public function isPaymentConfirmed(): bool
    {
        return $this->payment_status === 'confirmed';
    }

    public function isGuardianVerified(): bool
    {
        return $this->guardian_verified_at !== null;
    }

    // Trust badge stack — three independently-earned signals, shown instead of
    // one binary "Verified" so a seeker can see exactly what's been checked.
    public function trustBadges(): array
    {
        return [
            'payment' => $this->isPaymentConfirmed(),
            'cnic' => $this->verification_status === 'verified',
            'guardian' => $this->isGuardianVerified(),
        ];
    }

    public function matchPercentageWith(NikahProfile $viewer): int
    {
        return $this->matchBreakdownWith($viewer)['percentage'];
    }

    // Same scoring as matchPercentageWith(), but returns the per-criterion
    // breakdown so the UI can explain "why 82%?" instead of a bare number.
    public function matchBreakdownWith(NikahProfile $viewer): array
    {
        $criteria = [];

        // Age match (viewer's preference vs this profile's age)
        if ($viewer->pref_min_age && $viewer->pref_max_age) {
            $criteria[] = [
                'label' => 'Age ('.$viewer->pref_min_age.'-'.$viewer->pref_max_age.')',
                'weight' => 20,
                'matched' => $this->age >= $viewer->pref_min_age && $this->age <= $viewer->pref_max_age,
            ];
        }

        // City match
        if ($viewer->pref_city) {
            $criteria[] = [
                'label' => 'City ('.$viewer->pref_city.')',
                'weight' => 15,
                'matched' => strtolower($this->city) === strtolower($viewer->pref_city),
            ];
        }

        // Sect match
        // pref_sect / pref_marital_status may list several values, or "Any"
        // (see NikahOptions::prefList) — "Any" adds no criterion.
        $prefSects = NikahOptions::prefList($viewer->pref_sect);
        if ($prefSects) {
            $criteria[] = [
                'label' => 'Sect ('.implode(', ', $prefSects).')',
                'weight' => 15,
                'matched' => in_array(strtolower($this->sect ?? ''), array_map('strtolower', $prefSects), true),
            ];
        }

        // Education match
        // 1 Jan 2027: "at least" this level (Master's meets Bachelor's), not
        // a text match; "Any" / N/A / old free text add no criterion.
        $prefEducation = \App\Support\NikahRequirements::educationOption(NikahOptions::prefList($viewer->pref_education)[0] ?? null);
        if ($prefEducation && $prefEducation !== 'N/A') {
            $criteria[] = [
                'label' => 'Education (at least '.$prefEducation.')',
                'weight' => 10,
                'matched' => ! \App\Support\NikahRequirements::educationFails($this->education, $prefEducation)
                    && \App\Support\NikahRequirements::educationOption($this->education) !== null,
            ];
        }

        // Marital status match
        $prefMarital = NikahOptions::prefList($viewer->pref_marital_status);
        if ($prefMarital) {
            $criteria[] = [
                'label' => 'Marital status',
                'weight' => 15,
                'matched' => in_array($this->marital_status, $prefMarital, true),
            ];
        }

        // Deen/lifestyle — assortative: people usually seek a similar practice
        // level, so these compare the viewer's own values against the
        // candidate's rather than needing a separate set of preference fields.
        if ($viewer->prayer_frequency) {
            $criteria[] = [
                'label' => 'Prayer regularity',
                'weight' => 15,
                'matched' => $this->prayer_frequency === $viewer->prayer_frequency,
            ];
        }

        if ($viewer->hijab_or_beard) {
            $criteria[] = [
                'label' => 'Hijab/Beard',
                'weight' => 10,
                'matched' => $this->hijab_or_beard === $viewer->hijab_or_beard,
            ];
        }

        if ($viewer->smokes) {
            $criteria[] = [
                'label' => 'Smoking',
                'weight' => 5,
                'matched' => $this->smokes === $viewer->smokes,
            ];
        }

        if ($viewer->diet) {
            $criteria[] = [
                'label' => 'Diet',
                'weight' => 5,
                'matched' => $this->diet === $viewer->diet,
            ];
        }

        // Ethnicity is no longer asked or matched on (owner, 12 Dec 2026).

        $total = array_sum(array_column($criteria, 'weight'));
        $score = array_sum(array_map(fn ($c) => $c['matched'] ? $c['weight'] : 0, $criteria));

        return [
            'percentage' => $total === 0 ? 0 : (int) round(($score / $total) * 100),
            'criteria' => $criteria,
        ];
    }

    public function savedProfiles()
    {
        return $this->hasMany(NikahSavedProfile::class, 'nikah_profile_id');
    }

    public function savedByProfiles()
    {
        return $this->hasMany(NikahSavedProfile::class, 'saved_profile_id');
    }

    public function blockedProfiles()
    {
        return $this->hasMany(NikahBlock::class, 'blocker_profile_id');
    }

    public function photos()
    {
        return $this->hasMany(NikahPhoto::class)->orderBy('order');
    }

    public function primaryPhoto(): ?NikahPhoto
    {
        return $this->photos()->where('is_primary', true)->first()
            ?? $this->photos()->first();
    }

    public function moderationNotes()
    {
        return $this->hasMany(NikahModerationNote::class)->latest();
    }

    // Log of every time staff posted this profile's shareSummary() card to
    // an external marketing channel — see NikahProfileShare's own comment.
    public function shares()
    {
        return $this->hasMany(NikahProfileShare::class)->latest();
    }

    // A ready-to-paste, plain-text profile card for admins to share in
    // WhatsApp groups / Messenger / elsewhere while matchmaking. Deliberately
    // excludes CNIC, guardian contact, and payment info — those stay
    // internal. Missing fields render as ***** rather than being dropped, so
    // the card keeps its shape wherever it's pasted.
    //
    // $withPublicLink false (14 Dec 2026): a member sharing SOMEONE ELSE's
    // profile (an interest they received) must not hand out that person's
    // personal link, which opens even a private profile. They get the
    // profile number and the Sallaamti nikah page instead.
    public function shareSummary(bool $withPublicLink = true): string
    {
        $field = fn ($value) => filled($value) ? $value : '*****';

        $lines = [
            '💍 *Sallaamti Nikah Profile* 💍',
            '🆔 Profile #'.$this->id,
            // Prominent either way — whoever receives this card on WhatsApp
            // should immediately know whether Sallaamti has verified this
            // profile or not, not have to ask.
            $this->verification_status === 'verified'
                ? '✅✅ *VERIFIED PROFILE* ✅✅'
                : '⚠️ *Not Yet Verified*',
            '',
            '⚧ Gender: '.$field($this->user?->gender ? ucfirst($this->user->gender) : null),
            '👤 Age: '.$field($this->age),
            '📏 Height: '.$field(NikahOptions::heightLabel($this->height)),
            '💑 Marital Status: '.$field(NikahOptions::MARITAL_STATUSES[$this->marital_status] ?? ($this->marital_status ? ucfirst(str_replace('_', ' ', $this->marital_status)) : null)),
            '🕌 Sect: '.$field($this->sect),
            '🎓 Education: '.$field($this->education),
            '💼 Profession: '.$field($this->profession),
            '🏙️ City: '.$field($this->city).($this->state ? ', '.$this->state : '').($this->country ? ', '.$this->country : ''),
            '👪 Family Type: '.$field($this->family_type),
            '🪪 Caste: '.$field($this->caste),
            '🗣️ Languages: '.$field($this->language),
            '🙏 Prayer: '.$field($this->prayer_frequency ? ucfirst($this->prayer_frequency) : null),
            '🧕 Hijab/Beard: '.$field($this->hijab_or_beard ? ucfirst($this->hijab_or_beard) : null),
            '🚭 Smoking: '.$field($this->smokes ? ucfirst($this->smokes) : null),
            '🍽️ Diet: '.$field($this->diet ? ucfirst(str_replace('_', ' ', $this->diet)) : null),
            '',
            '📝 *About:*',
            $field($this->about),
            '',
            '🔎 *Looking For:*',
            $field($this->expectations),
        ];

        // Only shown if at least one preference was actually set — an
        // empty "Partner Preferences" block with every line reading *****
        // would just be noise on an otherwise real profile card.
        $preferences = array_filter([
            $this->pref_min_age || $this->pref_max_age ? 'Age: '.($this->pref_min_age ?: 'any').'–'.($this->pref_max_age ?: 'any') : null,
            $this->pref_city ? 'City: '.$this->pref_city : null,
            $this->pref_sect ? 'Sect: '.implode(', ', NikahOptions::prefList($this->pref_sect) ?: ['Any']) : null,
            $this->pref_education ? 'Education: '.$this->pref_education : null,
            $this->pref_marital_status ? 'Marital Status: '.implode(', ', array_map(fn ($v) => NikahOptions::MARITAL_STATUSES[$v] ?? $v, NikahOptions::prefList($this->pref_marital_status)) ?: ['Any']) : null,
            $this->pref_income ? 'Income: '.$this->pref_income : null,
            $this->pref_other ? 'Other: '.$this->pref_other : null,
        ]);

        if ($preferences) {
            $lines[] = '';
            $lines[] = '🎯 *Partner Preferences:*';
            foreach ($preferences as $line) {
                $lines[] = '• '.$line;
            }
        }

        $lines = array_merge($lines, [
            '',
            ...($withPublicLink && $this->public_token
                ? ['👀 View full profile & show interest:', route('nikah.public-view', $this->public_token)]
                : ['👀 Search Profile #'.$this->id.' on Sallaamti:', route('nikah.landing')]),
            '',
            '✨ Register or log in free on Sallaamti.com to connect directly.',
        ]);

        return implode("\n", $lines);
    }

    // The caption used alongside the generic Male/Female branded template
    // graphic (never the member's real photo — see the graphics team's
    // "Nikah Proposal" card, matched in public/images/nikah-og-male.png /
    // nikah-og-female.png) when a profile is posted to Facebook/Instagram/
    // Threads/etc. Same full detail as shareSummary() above — by request,
    // not a shortened version — just with the WhatsApp *bold* markup
    // stripped, since Facebook/Instagram/Threads/Twitter render a literal
    // asterisk rather than bolding it.
    public function socialCaption(): string
    {
        return str_replace('*', '', $this->shareSummary());
    }

    // Same tracked fields as completenessPercentage() below, paired with a
    // human label and the matching input `id` on nikah/edit.blade.php so the
    // "Complete Your Profile" banner can link straight to what's missing
    // instead of dropping the member on the top of a long form.
    protected function trackedCompletenessFields(): array
    {
        return [
            // `photo` is the single required profile photo captured during
            // signup — deliberately not `photos()->exists()`, which is the
            // *separate*, optional gallery relationship. Checking the
            // gallery here meant a member who fully completed the wizard
            // (photo included) but never added extra gallery photos would
            // be told their profile photo was missing when it wasn't.
            'Profile Photo' => ['value' => $this->photo, 'anchor' => 'photo'],
            'Height' => ['value' => $this->height, 'anchor' => 'height'],
            'Sect' => ['value' => $this->sect, 'anchor' => 'sect'],
            'Caste' => ['value' => $this->caste, 'anchor' => 'caste'],
            'Education' => ['value' => $this->education, 'anchor' => 'education'],
            'Profession' => ['value' => $this->profession, 'anchor' => 'profession'],
            'Family Type' => ['value' => $this->family_type, 'anchor' => 'family_type'],
            'Guardian Relation' => ['value' => $this->guardian_relation, 'anchor' => 'guardian_relation_choice'],
            'About Yourself' => ['value' => $this->about, 'anchor' => 'about'],
            'Looking For' => ['value' => $this->expectations, 'anchor' => 'expectations'],
            'Partner Age Preference' => ['value' => $this->pref_min_age && $this->pref_max_age, 'anchor' => 'pref_min_age'],
        ];
    }

    // Percentage of the optional-but-valuable fields a seeker has filled in —
    // shown as a nudge on their profile page, not used for matching or search.
    public function completenessPercentage(): int
    {
        $fields = array_column($this->trackedCompletenessFields(), 'value');

        $filled = count(array_filter($fields, fn ($v) => ! empty($v)));
        $total = count($fields);

        return (int) round(($filled / $total) * 100);
    }

    // Which of the tracked fields are still empty, in the order they appear
    // on the edit form — used to name what's missing and to jump the member
    // straight to the first one instead of a generic "go complete it" link.
    public function missingFields(): array
    {
        return collect($this->trackedCompletenessFields())
            ->filter(fn ($field) => empty($field['value']))
            ->map(fn ($field, $label) => ['label' => $label, 'anchor' => $field['anchor']])
            ->values()
            ->all();
    }
}
