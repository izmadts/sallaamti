<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class Challenge extends Model
{
    public const TZ = 'Asia/Karachi';

    // Day-1 Fajr window for all of Pakistan in winter (Fajr start to after
    // sunrise, widest city). City-exact prayer times come with the app tab v2.
    public const FAJR_WINDOW = ['04:30', '08:00'];

    protected $fillable = [
        'slug', 'title', 'title_en', 'description', 'why_text', 'why_ref', 'cover_path', 'category',
        'starts_on', 'ends_on', 'target_days', 'window_type', 'window_start', 'window_end', 'checkin_label',
        'is_worship', 'sort_order', 'is_published', 'published_at',
        'description_en', 'why_text_en', 'why_ref_en', 'checkin_label_en',
        'rules', 'rules_en', 'whatsapp_group_url',
    ];

    // English app (X-Locale: en): the *_en text when there is one, else the Urdu.
    // Set by the website controller: its challenge pages are Urdu pages.
    public static bool $forceUrdu = false;

    public static function isEnglish(): bool
    {
        return ! self::$forceUrdu && app()->getLocale() !== 'ur';
    }

    public function localized(string $field): ?string
    {
        $en = $this->{$field.'_en'} ?? null;

        return (self::isEnglish() && filled($en)) ? $en : $this->{$field};
    }

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'is_worship' => 'boolean',
            'is_published' => 'boolean',
            'published_at' => 'datetime',
            // Production PDO returns uncast integer columns as strings.
            'target_days' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function participants(): HasMany
    {
        return $this->hasMany(ChallengeParticipant::class);
    }

    public function checkins(): HasMany
    {
        return $this->hasMany(ChallengeCheckin::class);
    }

    public function scopePublished($q)
    {
        return $q->where('is_published', true);
    }

    // Published and not over yet (ends_on is inclusive, Pakistan date).
    public function scopeLive($q)
    {
        $today = static::today()->toDateString();

        return $q->published()->where(fn ($w) => $w->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today));
    }

    public static function now(): Carbon
    {
        return Carbon::now(self::TZ);
    }

    public static function today(): Carbon
    {
        return static::now()->startOfDay();
    }

    public function coverUrl(): ?string
    {
        if (! $this->cover_path) {
            return null;
        }

        return str_starts_with($this->cover_path, 'images/') ? asset($this->cover_path) : asset('storage/'.$this->cover_path);
    }

    /** @return array{0: string, 1: string}|null  [start, end] as H:i, or null for "any time of day" */
    public function window(): ?array
    {
        return match ($this->window_type) {
            'fajr' => self::FAJR_WINDOW,
            'custom' => [substr((string) $this->window_start, 0, 5), substr((string) $this->window_end, 0, 5)],
            default => null,
        };
    }

    public function hasStarted(?CarbonInterface $at = null): bool
    {
        $at ??= static::now();

        return $at->copy()->startOfDay()->gte($this->starts_on->copy()->shiftTimezone(self::TZ)->startOfDay());
    }

    public function hasEnded(?CarbonInterface $at = null): bool
    {
        $at ??= static::now();

        return $this->ends_on !== null && $at->copy()->startOfDay()->gt($this->ends_on->copy()->shiftTimezone(self::TZ)->startOfDay());
    }

    public function isWindowOpen(?CarbonInterface $at = null): bool
    {
        $at ??= static::now();
        $w = $this->window();
        if ($w === null) {
            return true;
        }
        $hm = $at->copy()->setTimezone(self::TZ)->format('H:i');

        return $hm >= $w[0] && $hm < $w[1];
    }

    public function windowLabelUr(): ?string
    {
        $w = $this->window();
        if ($w === null) {
            return null;
        }
        $fmt = fn (string $t) => Carbon::createFromFormat('H:i', $t, self::TZ)->format('g:i');
        if (self::isEnglish()) {
            return $fmt($w[0]).' to '.$fmt($w[1]).' in the morning';
        }

        return 'صبح '.$fmt($w[0]).' سے '.$fmt($w[1]).' بجے تک';
    }

    /** One rule per line; both languages are shown together (owner, 5 Dec 2026). */
    public function rulesList(string $lang = 'ur'): array
    {
        $text = $lang === 'en' ? $this->rules_en : $this->rules;

        // Split on real line breaks only. A bare /\R/ (no /u) also matched the
        // byte 0x85 inside Urdu letters like "م", cutting them in half: the
        // web page showed broken letters and the app API failed to encode
        // the JSON (500), 5 Dec 2026.
        return array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) $text))));
    }

    // Official Sallaamti WhatsApp group (owner, 5 Dec 2026): details and queries.
    public const OFFICIAL_WHATSAPP_GROUP = 'https://chat.whatsapp.com/DV0lQQZAiluBqqEMZl1sLf';

    /** The challenge's own group, else Admin > Settings, else the official group. */
    public function whatsappGroupUrl(): ?string
    {
        return $this->whatsapp_group_url ?: (setting('challenge_whatsapp_group') ?: self::OFFICIAL_WHATSAPP_GROUP);
    }

    /** Follow icons: the WhatsApp channel always, the others once set in Admin > Settings. */
    public static function socialLinks(): array
    {
        return array_filter([
            'whatsapp_channel' => 'https://whatsapp.com/channel/0029Vakde1SFcowDP3r6C20f',
            'facebook' => setting('social_facebook') ?: null,
            'instagram' => setting('social_instagram') ?: null,
            'youtube' => setting('social_youtube') ?: null,
            'tiktok' => setting('social_tiktok') ?: null,
        ]);
    }

    public function checkinLabel(): string
    {
        if (self::isEnglish()) {
            return $this->checkin_label_en ?: ($this->is_worship ? 'Alhamdulillah, done today' : 'Done today');
        }

        return $this->checkin_label ?: ($this->is_worship ? 'الحمدللہ، آج ادا کیا' : 'آج مکمل کیا');
    }

    /** Community totals only: never any one member's data. Cached for a minute. */
    public function counters(): array
    {
        return Cache::remember("challenge:{$this->id}:counters:".static::today()->toDateString(), 60, fn () => [
            'joined' => $this->participants()->count(),
            'today' => $this->checkins()->whereDate('day', static::today()->toDateString())->count(),
            'completed' => $this->participants()->whereNotNull('completed_at')->count(),
        ]);
    }

    public function forgetCounters(): void
    {
        Cache::forget("challenge:{$this->id}:counters:".static::today()->toDateString());
    }

    public function participantFor(?User $user): ?ChallengeParticipant
    {
        return $user ? $this->participants()->where('user_id', $user->id)->first() : null;
    }

    public function shareUrl(): string
    {
        return route('challenges.show', $this);
    }

    public static function playUrl(string $source = 'challenge'): string
    {
        return 'https://play.google.com/store/apps/details?id=com.sallaamti.app&referrer='
            .rawurlencode("utm_source={$source}&utm_campaign=challenges");
    }
}
