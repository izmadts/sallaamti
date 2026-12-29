<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, HasRoles;


    // New account (or phone changed) whose number matches a lead -> that lead
    // becomes "Account Registered" until a Nikah profile is made (owner, 12 Nov 2026).
    protected static function booted(): void
    {
        static::saved(function (User $user) {
            if ($user->wasRecentlyCreated || $user->wasChanged('phone')) {
                try {
                    Lead::syncForUser($user);
                } catch (\Throwable $e) {
                    \Log::error('Lead status sync (user ' . $user->id . ') failed: ' . $e->getMessage());
                }
            }
        });
    }

    protected $fillable = [
        'name',
        'username',
        'public_bio',
        'email',
        'phone',
        'gender',
        'city',
        'avatar',
        'password',
        'must_change_password',
        'has_real_password',
        'pin',
        'provider',
        'provider_id',
        'nikah_module_enabled',
        'quran_module_enabled',
        'counseling_module_enabled',
        'skills_module_enabled',
        'current_streak',
        'longest_streak',
        'last_active_date',
        'whatsapp_notify_opt_in',
        'newsletter_opt_out',
        'notification_sound_enabled',
        'counselor_bio',
        'teacher_vetting_status',
        'teacher_vetting_notes',
        'teacher_vetted_at',
    ];

    protected $hidden = [
        'password',
        'pin',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'email_verified_at' => 'datetime',
            'deactivated_at' => 'datetime',
            'wall_blocked_until' => 'datetime',
            'teacher_vetted_at' => 'datetime',
            'last_active_date' => 'date',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'has_real_password' => 'boolean',
            'pin' => 'hashed',
            'nikah_module_enabled' => 'boolean',
            'notification_sound_enabled' => 'boolean',
            'quran_module_enabled' => 'boolean',
            'counseling_module_enabled' => 'boolean',
            'skills_module_enabled' => 'boolean',
            'whatsapp_notify_opt_in' => 'boolean',
            'show_achievements' => 'boolean',
            'show_donor_badges' => 'boolean',
        ];
    }

    public function trustedDevices()
    {
        return $this->hasMany(TrustedDevice::class);
    }

    public function isDeactivated(): bool
    {
        return $this->deactivated_at !== null;
    }

    public function isApprovedTeacher(): bool
    {
        return $this->teacher_vetting_status === 'approved';
    }

    public function deactivate(): void
    {
        $this->forceFill(['deactivated_at' => now()])->save();

        $this->nikahProfile()->update(['is_active' => false]);
    }

    public function reactivate(): void
    {
        $this->forceFill(['deactivated_at' => null])->save();

        $this->nikahProfile()->update(['is_active' => true]);
    }

    public function nikahProfile()
    {
        return $this->hasOne(NikahProfile::class);
    }

    /** The parent who made and manages this account ("profile for my son/daughter"). */
    public function guardian()
    {
        return $this->belongsTo(User::class, 'guardian_user_id');
    }

    /** Son/daughter accounts this person made and manages. */
    public function wards()
    {
        return $this->hasMany(User::class, 'guardian_user_id');
    }

    public function pushSubscriptions()
    {
        return $this->hasMany(PushSubscription::class);
    }

    public function duaRequests()
    {
        return $this->hasMany(DuaRequest::class);
    }
    // Web pages show other members' pictures too (Wall comments, post
    // authors, counselor picker). The picture route needs a login, so a
    // visitor who isn't logged in gets the initials picture instead of a
    // login redirect. ?v= changes with the file, so browsers can keep it
    // (13 Dec 2026: one member's picture was requested ~1,300 times a day).
    public function avatarUrl(): string
    {
        if ($this->avatar && auth()->check()) {
            return route('user.avatar', ['user' => $this, 'v' => substr(md5($this->avatar), 0, 8)]);
        }

        return $this->defaultAvatarUrl();
    }

    public const COUNSELOR_DEFAULT_AVATAR = 'images/nikah-counselor-avatar.jpg';

    // No uploaded picture: a Nikah Counselor gets the Sallaamti "Nikah
    // Counselor" badge (owner, 27 Dec 2026), everyone else their initials.
    public function defaultAvatarUrl(): string
    {
        if ($this->hasAnyRole(['matchmaker', 'matchmaker_trainee'])) {
            return asset(self::COUNSELOR_DEFAULT_AVATAR);
        }

        return 'https://ui-avatars.com/api/?name=' . urlencode($this->name) . '&background=0D8ABC&color=fff';
    }

    // Same fallback as avatarUrl(), but pointed at the Sanctum-authenticated
    // Api\V1\AvatarController route instead of the web (session-auth,
    // owner/admin-only) one — see that controller's docblock for why a
    // separate, more permissive route exists for mobile.
    public function apiAvatarUrl(): string
    {
        return $this->apiAvatarPath()
            ? route('api.v1.avatar', ['user' => $this, 'v' => substr(md5($this->apiAvatarPath()), 0, 8)])
            : $this->defaultAvatarUrl();
    }

    // Only the picture the person uploaded as their avatar. Owner, 27 Dec
    // 2026: a counselor's application selfie is for our internal identity
    // check and must never be shown as their picture (it was the fallback
    // from 28 Nov to 27 Dec 2026); without an avatar the initials show.
    public function apiAvatarPath(): ?string
    {
        return $this->avatar ?: null;
    }
    public function enrollments()
    {
        return $this->hasMany(Enrollment::class);
    }

    public function certificates()
    {
        return $this->hasMany(Certificate::class);
    }

    public function donations()
    {
        return $this->hasMany(Donation::class);
    }

    // This member's own support conversation with the Sallaamti team.
    public function adminMessages()
    {
        return $this->hasMany(AdminMessage::class);
    }

    public function posts()
    {
        return $this->hasMany(Post::class);
    }

    // Posts need a stable, URL-safe handle for the author's public byline
    // link, but accounts are created without ever choosing one (registration
    // only asks for name/identifier) — generate it lazily, the first time
    // it's actually needed (submitting a post), rather than backfilling
    // every existing account up front for a feature most won't use.
    public function ensureUsername(): string
    {
        if ($this->username) {
            return $this->username;
        }

        $base = \Illuminate\Support\Str::slug($this->name) ?: 'member';
        $candidate = $base;
        $suffix = 1;

        while (static::where('username', $candidate)->where('id', '!=', $this->id)->exists()) {
            $candidate = $base . '-' . (++$suffix);
        }

        $this->forceFill(['username' => $candidate])->save();

        return $candidate;
    }

    public function counselingBookings()
    {
        return $this->hasMany(CounselingBooking::class, 'member_id');
    }

    // How this account was created — surfaced to admins so they can tell
    // Google/Facebook/WhatsApp-OTP/direct-password signups apart. Accounts
    // created before this was tracked have no `provider` value.
    public function joinSourceLabel(): string
    {
        return match ($this->provider) {
            'google' => '🔵 Google',
            'facebook' => '🔷 Facebook',
            'whatsapp' => '💬 WhatsApp OTP',
            'password' => '📧 Email/Password',
            default => '❓ Unknown',
        };
    }
}
